<?php

namespace Tests\Unit\Services;

use App\Services\Payment\DTOs\PaymentRequestDTO;
use App\Services\Payment\Exceptions\YukkPaymentException;
use App\Services\Payment\YukkHttpClient;
use App\Services\Payment\YukkPaymentService;
use App\Services\Payment\YukkTokenManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class YukkPaymentServiceTest extends TestCase
{
    private YukkTokenManager&MockObject $tokenManager;
    private YukkHttpClient&MockObject $httpClient;
    private YukkPaymentService $service;

    private array $config = [
        'mid'              => 'PG Sandbox 49197',
        'notification_url' => 'https://example.com/payment/webhook',
        'callback_url'     => 'https://example.com/payment/callback',
        'client_secret'    => 'secret123',
        'timeout'          => [
            'ovo'         => 60,
            'credit_card' => 330,
            'va'          => 86400,
            'qris'        => 600,
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->tokenManager = $this->createMock(YukkTokenManager::class);
        $this->httpClient   = $this->createMock(YukkHttpClient::class);

        $this->tokenManager->method('getToken')->willReturn('test_bearer_token');

        $this->service = new YukkPaymentService(
            $this->tokenManager,
            $this->httpClient,
            $this->config,
        );
    }

    // -------------------------------------------------------------------------
    // QRIS
    // -------------------------------------------------------------------------

    public function test_create_qris_payment_success(): void
    {
        $this->httpClient
            ->expects($this->once())
            ->method('post')
            ->with('/v1/payment/qris', $this->anything(), 'test_bearer_token')
            ->willReturn([
                'error_code'  => '00',
                'order_id'    => 'ORDER-QRIS-001',
                'amount'      => 75000,
                'status'      => 'pending',
                'qris_url'    => 'https://qris.example.com/abc',
                'session_id'  => 'SESSION-QRIS',
                'expired_at'  => time() + 600,
            ]);

        $request = PaymentRequestDTO::fromArray([
            'order_id'       => 'ORDER-QRIS-001',
            'amount'         => 75000,
            'channel'        => PaymentRequestDTO::CHANNEL_QRIS,
            'customer_name'  => 'Andi',
            'customer_phone' => '081234567890',
            'customer_email' => 'andi@example.com',
        ]);

        $response = $this->service->createPayment($request);

        $this->assertTrue($response->success);
        $this->assertSame('ORDER-QRIS-001', $response->orderId);
        $this->assertSame('https://qris.example.com/abc', $response->qrisImageUrl);
    }

    // -------------------------------------------------------------------------
    // OVO
    // -------------------------------------------------------------------------

    public function test_create_ovo_payment_success(): void
    {
        $this->httpClient
            ->expects($this->once())
            ->method('post')
            ->with('/v1/payment/ovo', $this->callback(function ($payload) {
                return $payload['channel'] === 'OVO'
                    && $payload['timeout'] === 60
                    && $payload['mid'] === 'PG Sandbox 49197';
            }), 'test_bearer_token')
            ->willReturn([
                'error_code' => '00',
                'order_id'   => 'ORDER-OVO-001',
                'amount'     => 50000,
                'status'     => 'pending',
            ]);

        $request = PaymentRequestDTO::fromArray([
            'order_id'       => 'ORDER-OVO-001',
            'amount'         => 50000,
            'channel'        => PaymentRequestDTO::CHANNEL_OVO,
            'customer_name'  => 'Sari',
            'customer_phone' => '081298765432',
            'customer_email' => 'sari@example.com',
        ]);

        $response = $this->service->createPayment($request);

        $this->assertTrue($response->success);
    }

    // -------------------------------------------------------------------------
    // Virtual Account
    // -------------------------------------------------------------------------

    public function test_create_va_payment_includes_bank(): void
    {
        $this->httpClient
            ->expects($this->once())
            ->method('post')
            ->with('/v1/payment/va', $this->callback(function ($payload) {
                return $payload['bank'] === 'BCA' && $payload['channel'] === 'VA';
            }), 'test_bearer_token')
            ->willReturn([
                'error_code' => '00',
                'order_id'   => 'ORDER-VA-001',
                'amount'     => 200000,
                'status'     => 'pending',
                'va_number'  => '88081234567890',
            ]);

        $request = PaymentRequestDTO::fromArray([
            'order_id'       => 'ORDER-VA-001',
            'amount'         => 200000,
            'channel'        => PaymentRequestDTO::CHANNEL_VA,
            'customer_name'  => 'Dewi',
            'customer_phone' => '082111222333',
            'customer_email' => 'dewi@example.com',
            'va_bank'        => 'BCA',
        ]);

        $response = $this->service->createPayment($request);

        $this->assertTrue($response->success);
        $this->assertSame('88081234567890', $response->vaNumber);
    }

    // -------------------------------------------------------------------------
    // Credit Card
    // -------------------------------------------------------------------------

    public function test_create_credit_card_payment_includes_callback_url(): void
    {
        $this->httpClient
            ->expects($this->once())
            ->method('post')
            ->with('/v1/payment/credit-card', $this->callback(function ($payload) {
                return $payload['callback_url'] === 'https://example.com/payment/callback';
            }), 'test_bearer_token')
            ->willReturn([
                'error_code'  => '00',
                'order_id'    => 'ORDER-CC-001',
                'amount'      => 500000,
                'status'      => 'pending',
                'payment_url' => 'https://3ds.example.com/pay',
            ]);

        $request = PaymentRequestDTO::fromArray([
            'order_id'       => 'ORDER-CC-001',
            'amount'         => 500000,
            'channel'        => PaymentRequestDTO::CHANNEL_CREDIT_CARD,
            'customer_name'  => 'Rudi',
            'customer_phone' => '081399887766',
            'customer_email' => 'rudi@example.com',
        ]);

        $response = $this->service->createPayment($request);

        $this->assertTrue($response->success);
        $this->assertSame('https://3ds.example.com/pay', $response->paymentUrl);
    }

    // -------------------------------------------------------------------------
    // Error handling
    // -------------------------------------------------------------------------

    public function test_it_throws_payment_exception_on_runtime_error(): void
    {
        $this->httpClient
            ->method('post')
            ->willThrowException(new \RuntimeException('Connection refused'));

        $request = PaymentRequestDTO::fromArray([
            'order_id'       => 'ORDER-ERR-001',
            'amount'         => 10000,
            'channel'        => PaymentRequestDTO::CHANNEL_QRIS,
            'customer_name'  => 'Err',
            'customer_phone' => '081200000000',
            'customer_email' => 'err@example.com',
        ]);

        $this->expectException(YukkPaymentException::class);

        $this->service->createPayment($request);
    }

    // -------------------------------------------------------------------------
    // Webhook signature
    // -------------------------------------------------------------------------

    public function test_webhook_signature_valid(): void
    {
        $payload   = ['order_id' => 'X', 'status' => 'SUCCESS', 'amount' => 50000];
        $raw       = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $signature = hash_hmac('sha256', $raw, 'secret123');

        $this->assertTrue($this->service->verifyWebhookSignature($payload, $signature));
    }

    public function test_webhook_signature_invalid(): void
    {
        $payload = ['order_id' => 'X', 'status' => 'SUCCESS'];

        $this->assertFalse($this->service->verifyWebhookSignature($payload, 'wrong_sig'));
    }

    // -------------------------------------------------------------------------
    // Payload structure
    // -------------------------------------------------------------------------

    public function test_base_payload_contains_required_fields(): void
    {
        $capturedPayload = null;

        $this->httpClient
            ->method('post')
            ->with($this->anything(), $this->callback(function ($payload) use (&$capturedPayload) {
                $capturedPayload = $payload;
                return true;
            }), $this->anything())
            ->willReturn(['error_code' => '00', 'order_id' => 'X', 'amount' => 10000, 'status' => 'pending']);

        $request = PaymentRequestDTO::fromArray([
            'order_id'       => 'ORDER-BASE-001',
            'amount'         => 10000,
            'channel'        => PaymentRequestDTO::CHANNEL_QRIS,
            'customer_name'  => 'Joko',
            'customer_phone' => '081200001111',
            'customer_email' => 'joko@example.com',
            'description'    => 'Test payment',
        ]);

        $this->service->createPayment($request);

        $this->assertArrayHasKey('mid', $capturedPayload);
        $this->assertArrayHasKey('merchant_ref_no', $capturedPayload);
        $this->assertArrayHasKey('amount', $capturedPayload);
        $this->assertArrayHasKey('notification_url', $capturedPayload);
        $this->assertSame('PG Sandbox 49197', $capturedPayload['mid']);
        $this->assertSame('Test payment', $capturedPayload['description']);
    }
}
