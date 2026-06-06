<?php

namespace Tests\Integration;

use App\Services\Payment\DTOs\PaymentRequestDTO;
use App\Services\Payment\YukkHttpClient;
use App\Services\Payment\YukkPaymentService;
use App\Services\Payment\YukkTokenManager;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Full-stack integration tests: real service + real HTTP client, Http::fake for network.
 */
class YukkPaymentFlowTest extends TestCase
{
    private YukkPaymentService $service;

    private array $config = [
        'environment'      => 'sandbox',
        'base_url'         => ['sandbox' => 'https://dev.api.yukkpay.com', 'production' => ''],
        'client_id'        => 'test-id',
        'client_secret'    => 'test-secret',
        'scope'            => 'yukk.payment-gateway',
        'mid'              => 'PG Sandbox 49197',
        'notification_url' => 'https://example.com/payment/webhook',
        'callback_url'     => 'https://example.com/payment/callback',
        'timeout'          => ['ovo' => 60, 'credit_card' => 330, 'va' => 86400, 'qris' => 600],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $httpClient   = new YukkHttpClient($this->config);
        $cache        = new Repository(new ArrayStore());
        $tokenManager = new YukkTokenManager($httpClient, $cache);
        $this->service = new YukkPaymentService($tokenManager, $httpClient, $this->config);
    }

    private function fakeToken(): void
    {
        Http::fake([
            'dev.api.yukkpay.com/auth/openapi/v1.0/access-token/b2b' => Http::response([
                'accessToken' => 'integration_token',
                'tokenType'   => 'Bearer',
                'expiresIn'   => 3600,
            ], 200),
        ]);
    }

    // -------------------------------------------------------------------------
    // Full QRIS flow
    // -------------------------------------------------------------------------

    public function test_full_qris_payment_flow(): void
    {
        Http::fake([
            'dev.api.yukkpay.com/auth/openapi/v1.0/access-token/b2b' => Http::response([
                'accessToken' => 'integration_token',
                'expiresIn'   => 3600,
            ], 200),
            'dev.api.yukkpay.com/v1/payment/qris' => Http::response([
                'error_code' => '00',
                'order_id'   => 'FLOW-QRIS-001',
                'amount'     => 50000,
                'status'     => 'pending',
                'qris_url'   => 'https://qris.example.com/img',
                'session_id' => 'SES-QRIS',
                'expired_at' => time() + 600,
            ], 200),
        ]);

        $request = PaymentRequestDTO::fromArray([
            'order_id'       => 'FLOW-QRIS-001',
            'amount'         => 50000,
            'channel'        => PaymentRequestDTO::CHANNEL_QRIS,
            'customer_name'  => 'Eko',
            'customer_phone' => '081211112222',
            'customer_email' => 'eko@example.com',
        ]);

        $response = $this->service->createPayment($request);

        $this->assertTrue($response->success);
        $this->assertSame('FLOW-QRIS-001', $response->orderId);
        $this->assertSame('https://qris.example.com/img', $response->qrisImageUrl);
        $this->assertSame('SES-QRIS', $response->sessionId);

        // Token endpoint called once
        Http::assertSentCount(2); // 1 auth + 1 payment
    }

    // -------------------------------------------------------------------------
    // Token is reused across multiple calls
    // -------------------------------------------------------------------------

    public function test_token_is_cached_between_payment_calls(): void
    {
        Http::fake([
            'dev.api.yukkpay.com/auth/openapi/v1.0/access-token/b2b' => Http::response([
                'accessToken' => 'cached_token',
                'expiresIn'   => 3600,
            ], 200),
            'dev.api.yukkpay.com/v1/payment/qris' => Http::response([
                'error_code' => '00', 'order_id' => 'X', 'amount' => 1000, 'status' => 'pending',
            ], 200),
        ]);

        $make = fn (string $id) => PaymentRequestDTO::fromArray([
            'order_id' => $id, 'amount' => 1000, 'channel' => 'qris',
            'customer_name' => 'A', 'customer_phone' => '081200000001', 'customer_email' => 'a@b.com',
        ]);

        $this->service->createPayment($make('ORD-1'));
        $this->service->createPayment($make('ORD-2'));

        // Auth endpoint should only be hit once
        Http::assertSent(function (Request $request) {
            return str_contains($request->url(), '/auth/openapi/v1.0/access-token/b2b');
        });

        $authRequests = collect(Http::recorded())->filter(
            fn ($pair) => str_contains($pair[0]->url(), '/auth/openapi/v1.0/access-token/b2b')
        );
        $this->assertCount(1, $authRequests);
    }

    // -------------------------------------------------------------------------
    // VA flow
    // -------------------------------------------------------------------------

    public function test_full_va_payment_flow(): void
    {
        Http::fake([
            'dev.api.yukkpay.com/auth/openapi/v1.0/access-token/b2b' => Http::response([
                'accessToken' => 'tok', 'expiresIn' => 3600,
            ], 200),
            'dev.api.yukkpay.com/v1/payment/va' => Http::response([
                'error_code' => '00',
                'order_id'   => 'FLOW-VA-001',
                'amount'     => 200000,
                'status'     => 'pending',
                'va_number'  => '8801234567890123',
            ], 200),
        ]);

        $request = PaymentRequestDTO::fromArray([
            'order_id'       => 'FLOW-VA-001',
            'amount'         => 200000,
            'channel'        => PaymentRequestDTO::CHANNEL_VA,
            'customer_name'  => 'Rina',
            'customer_phone' => '082133334444',
            'customer_email' => 'rina@example.com',
            'va_bank'        => 'BNI',
        ]);

        $response = $this->service->createPayment($request);

        $this->assertTrue($response->success);
        $this->assertSame('8801234567890123', $response->vaNumber);

        Http::assertSent(fn ($req) => isset($req->data()['bank']) && $req->data()['bank'] === 'BNI' && $req->data()['channel'] === 'VA');
    }

    // -------------------------------------------------------------------------
    // Status check
    // -------------------------------------------------------------------------

    public function test_status_check_flow(): void
    {
        Http::fake([
            'dev.api.yukkpay.com/auth/openapi/v1.0/access-token/b2b' => Http::response([
                'accessToken' => 'tok', 'expiresIn' => 3600,
            ], 200),
            'dev.api.yukkpay.com/v1/payment/status*' => Http::response([
                'status'          => 'SUCCESS',
                'merchant_ref_no' => 'FLOW-STAT-001',
                'amount'          => 50000,
            ], 200),
        ]);

        $status = $this->service->checkStatus('FLOW-STAT-001');

        $this->assertSame('SUCCESS', $status['status']);
        $this->assertSame('FLOW-STAT-001', $status['merchant_ref_no']);
    }

    // -------------------------------------------------------------------------
    // Webhook signature verification
    // -------------------------------------------------------------------------

    public function test_webhook_signature_verification(): void
    {
        $payload   = ['merchant_ref_no' => 'X', 'status' => 'SUCCESS', 'amount' => 50000];
        $raw       = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $signature = hash_hmac('sha256', $raw, 'test-secret');

        $this->assertTrue($this->service->verifyWebhookSignature($payload, $signature));
        $this->assertFalse($this->service->verifyWebhookSignature($payload, 'tampered'));
    }
}
