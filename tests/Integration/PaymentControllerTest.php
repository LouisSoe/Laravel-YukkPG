<?php

namespace Tests\Integration;

use App\Models\Payment;
use App\Services\Payment\DTOs\PaymentResponseDTO;
use App\Services\Payment\YukkPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentControllerTest extends TestCase
{
    use RefreshDatabase;

    private function mockPaymentService(): \Mockery\MockInterface
    {
        $mock = \Mockery::mock(YukkPaymentService::class);
        $this->app->instance(YukkPaymentService::class, $mock);

        return $mock;
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'order_id'       => 'ORDER-INT-' . uniqid(),
            'amount'         => 50000,
            'channel'        => 'qris',
            'customer_name'  => 'Budi Santoso',
            'customer_phone' => '081234567890',
            'customer_email' => 'budi@example.com',
        ], $overrides);
    }

    // -------------------------------------------------------------------------
    // POST /payment/create
    // -------------------------------------------------------------------------

    public function test_create_payment_returns_201_on_success(): void
    {
        $mock = $this->mockPaymentService();
        $mock->shouldReceive('createPayment')
            ->once()
            ->andReturn(new PaymentResponseDTO(
                success: true,
                orderId: 'ORDER-INT-001',
                channel: 'qris',
                amount: 50000,
                status: 'pending',
                qrisImageUrl: 'https://qris.example.com/img',
                sessionId: 'SESSION-ABC',
                expiredAt: time() + 600,
            ));

        $payload = $this->validPayload(['order_id' => 'ORDER-INT-001']);

        $response = $this->postJson('/payment/create', $payload);

        $response->assertStatus(201)
            ->assertJson(['success' => true])
            ->assertJsonPath('data.order_id', 'ORDER-INT-001');
    }

    public function test_create_payment_persists_to_database(): void
    {
        $mock = $this->mockPaymentService();
        $mock->shouldReceive('createPayment')
            ->once()
            ->andReturn(new PaymentResponseDTO(
                success: true,
                orderId: 'ORDER-DB-001',
                channel: 'qris',
                amount: 75000,
                status: 'pending',
                sessionId: 'SES-DB',
            ));

        $this->postJson('/payment/create', $this->validPayload(['order_id' => 'ORDER-DB-001', 'amount' => 75000]));

        $this->assertDatabaseHas('payments', [
            'order_id' => 'ORDER-DB-001',
            'amount'   => 75000,
            'status'   => 'pending',
        ]);
    }

    public function test_create_payment_returns_422_on_gateway_failure(): void
    {
        $mock = $this->mockPaymentService();
        $mock->shouldReceive('createPayment')
            ->once()
            ->andReturn(PaymentResponseDTO::failure(
                'ORDER-FAIL-001', 'qris', 50000, 'DECLINED', 'Payment declined'
            ));

        $response = $this->postJson('/payment/create', $this->validPayload(['order_id' => 'ORDER-FAIL-001']));

        $response->assertStatus(422)
            ->assertJson(['success' => false])
            ->assertJsonPath('error_code', 'DECLINED');
    }

    public function test_create_payment_validates_required_fields(): void
    {
        $response = $this->postJson('/payment/create', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['order_id', 'amount', 'channel', 'customer_name', 'customer_phone', 'customer_email']);
    }

    public function test_create_payment_validates_minimum_amount(): void
    {
        $response = $this->postJson('/payment/create', $this->validPayload(['amount' => 500]));

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['amount']);
    }

    public function test_create_payment_validates_channel(): void
    {
        $response = $this->postJson('/payment/create', $this->validPayload(['channel' => 'bitcoin']));

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['channel']);
    }

    public function test_create_payment_validates_duplicate_order_id(): void
    {
        Payment::factory()->create(['order_id' => 'DUPLICATE-001']);

        $response = $this->postJson('/payment/create', $this->validPayload(['order_id' => 'DUPLICATE-001']));

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['order_id']);
    }

    public function test_create_va_payment_requires_bank(): void
    {
        $response = $this->postJson('/payment/create', $this->validPayload([
            'channel' => 'virtual_account',
            'va_bank' => null,
        ]));

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['va_bank']);
    }

    public function test_create_payment_returns_503_on_auth_exception(): void
    {
        $mock = $this->mockPaymentService();
        $mock->shouldReceive('createPayment')
            ->andThrow(new \App\Services\Payment\Exceptions\YukkAuthException('Auth failed'));

        $response = $this->postJson('/payment/create', $this->validPayload());

        $response->assertStatus(503)
            ->assertJson(['success' => false]);
    }

    // -------------------------------------------------------------------------
    // GET /payment/{orderId}/status
    // -------------------------------------------------------------------------

    public function test_status_returns_payment_info(): void
    {
        $payment = Payment::factory()->create(['order_id' => 'ORDER-STATUS-001', 'status' => 'pending']);

        $mock = $this->mockPaymentService();
        $mock->shouldReceive('checkStatus')
            ->with('ORDER-STATUS-001')
            ->andReturn(['status' => 'PENDING', 'amount' => 50000]);

        $response = $this->getJson('/payment/ORDER-STATUS-001/status');

        $response->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertJsonPath('local_status', 'pending');
    }

    public function test_status_updates_local_record_on_success_gateway_status(): void
    {
        $payment = Payment::factory()->create(['order_id' => 'ORDER-UPD-001', 'status' => 'pending']);

        $mock = $this->mockPaymentService();
        $mock->shouldReceive('checkStatus')
            ->andReturn(['status' => 'SUCCESS', 'amount' => 50000]);

        $this->getJson('/payment/ORDER-UPD-001/status');

        $this->assertDatabaseHas('payments', [
            'order_id' => 'ORDER-UPD-001',
            'status'   => 'success',
        ]);
    }

    public function test_status_returns_404_for_unknown_order(): void
    {
        $this->getJson('/payment/NONEXISTENT/status')
            ->assertStatus(404);
    }

    // -------------------------------------------------------------------------
    // POST /payment/webhook
    // -------------------------------------------------------------------------

    public function test_webhook_updates_payment_status(): void
    {
        Payment::factory()->create(['order_id' => 'ORDER-WH-001', 'status' => 'pending']);

        $payload   = ['merchant_ref_no' => 'ORDER-WH-001', 'status' => 'SUCCESS', 'amount' => 50000];
        $raw       = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $signature = hash_hmac('sha256', $raw, config('yukk.client_secret'));

        $mock = $this->mockPaymentService();
        $mock->shouldReceive('verifyWebhookSignature')
            ->andReturn(true);

        $response = $this->postJson('/payment/webhook', $payload, [
            'X-YUKK-Signature' => $signature,
        ]);

        $response->assertStatus(200)
            ->assertJson(['message' => 'OK']);

        $this->assertDatabaseHas('payments', [
            'order_id' => 'ORDER-WH-001',
            'status'   => 'success',
        ]);
    }

    public function test_webhook_rejects_invalid_signature(): void
    {
        $mock = $this->mockPaymentService();
        $mock->shouldReceive('verifyWebhookSignature')
            ->andReturn(false);

        $response = $this->postJson('/payment/webhook', ['order_id' => 'X'], [
            'X-YUKK-Signature' => 'invalid',
        ]);

        $response->assertStatus(401);
    }

    // -------------------------------------------------------------------------
    // GET /payment/callback
    // -------------------------------------------------------------------------

    public function test_callback_returns_order_info(): void
    {
        $response = $this->getJson('/payment/callback?order_id=ORDER-CB-001&status=SUCCESS');

        $response->assertStatus(200)
            ->assertJsonPath('order_id', 'ORDER-CB-001')
            ->assertJsonPath('status', 'SUCCESS');
    }
}
