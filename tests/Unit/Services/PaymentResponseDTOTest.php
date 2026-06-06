<?php

namespace Tests\Unit\Services;

use App\Services\Payment\DTOs\PaymentResponseDTO;
use PHPUnit\Framework\TestCase;

class PaymentResponseDTOTest extends TestCase
{
    public function test_success_response_from_array(): void
    {
        $data = [
            'error_code'  => '00',
            'order_id'    => 'ORDER-001',
            'amount'      => 50000,
            'status'      => 'pending',
            'payment_url' => 'https://pay.example.com/qris/abc',
            'session_id'  => 'SESSION-XYZ',
            'expired_at'  => 1700000000,
        ];

        $dto = PaymentResponseDTO::fromArray($data, 'qris');

        $this->assertTrue($dto->success);
        $this->assertSame('ORDER-001', $dto->orderId);
        $this->assertSame(50000, $dto->amount);
        $this->assertSame('https://pay.example.com/qris/abc', $dto->paymentUrl);
        $this->assertSame('SESSION-XYZ', $dto->sessionId);
    }

    public function test_failure_response_from_array(): void
    {
        $data = [
            'error_code'    => '99',
            'error_message' => 'Transaction declined',
            'order_id'      => 'ORDER-002',
            'amount'        => 10000,
            'status'        => 'failed',
        ];

        $dto = PaymentResponseDTO::fromArray($data, 'ovo');

        $this->assertFalse($dto->success);
        $this->assertSame('failed', $dto->status);
        $this->assertSame('99', $dto->errorCode);
    }

    public function test_static_failure_factory(): void
    {
        $dto = PaymentResponseDTO::failure('ORDER-003', 'qris', 25000, 'TIMEOUT', 'Request timed out');

        $this->assertFalse($dto->success);
        $this->assertSame('ORDER-003', $dto->orderId);
        $this->assertSame('TIMEOUT', $dto->errorCode);
        $this->assertSame('Request timed out', $dto->errorMessage);
        $this->assertSame('failed', $dto->status);
    }

    public function test_to_array_contains_expected_keys(): void
    {
        $dto = PaymentResponseDTO::failure('X', 'qris', 0, 'ERR', 'msg');
        $arr = $dto->toArray();

        $this->assertArrayHasKey('success', $arr);
        $this->assertArrayHasKey('order_id', $arr);
        $this->assertArrayHasKey('channel', $arr);
        $this->assertArrayHasKey('status', $arr);
        $this->assertArrayHasKey('payment_url', $arr);
        $this->assertArrayHasKey('error_code', $arr);
        $this->assertArrayHasKey('error_message', $arr);
    }

    public function test_va_number_is_extracted(): void
    {
        $data = [
            'error_code' => '00',
            'order_id'   => 'VA-001',
            'amount'     => 100000,
            'status'     => 'pending',
            'va_number'  => '1234567890123456',
        ];

        $dto = PaymentResponseDTO::fromArray($data, 'virtual_account');

        $this->assertSame('1234567890123456', $dto->vaNumber);
    }

    public function test_error_code_zero_string_is_success(): void
    {
        $data = [
            'error_code' => '0',
            'order_id'   => 'X',
            'amount'     => 1000,
            'status'     => 'pending',
        ];

        $dto = PaymentResponseDTO::fromArray($data, 'qris');

        $this->assertTrue($dto->success);
    }
}
