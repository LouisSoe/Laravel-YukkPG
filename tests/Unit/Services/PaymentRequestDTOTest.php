<?php

namespace Tests\Unit\Services;

use App\Services\Payment\DTOs\PaymentRequestDTO;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class PaymentRequestDTOTest extends TestCase
{
    private function validData(array $overrides = []): array
    {
        return array_merge([
            'order_id'       => 'ORDER-001',
            'amount'         => 50000,
            'channel'        => PaymentRequestDTO::CHANNEL_QRIS,
            'customer_name'  => 'Budi Santoso',
            'customer_phone' => '081234567890',
            'customer_email' => 'budi@example.com',
        ], $overrides);
    }

    public function test_it_creates_from_valid_array(): void
    {
        $dto = PaymentRequestDTO::fromArray($this->validData());

        $this->assertSame('ORDER-001', $dto->orderId);
        $this->assertSame(50000, $dto->amount);
        $this->assertSame(PaymentRequestDTO::CHANNEL_QRIS, $dto->channel);
    }

    public function test_it_throws_on_invalid_channel(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported payment channel');

        PaymentRequestDTO::fromArray($this->validData(['channel' => 'bitcoin']));
    }

    public function test_it_throws_on_zero_amount(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Amount must be greater than 0');

        PaymentRequestDTO::fromArray($this->validData(['amount' => 0]));
    }

    public function test_it_throws_on_negative_amount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        PaymentRequestDTO::fromArray($this->validData(['amount' => -1000]));
    }

    public function test_va_requires_bank(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('VA Bank is required');

        PaymentRequestDTO::fromArray($this->validData([
            'channel' => PaymentRequestDTO::CHANNEL_VA,
            'va_bank' => null,
        ]));
    }

    public function test_va_succeeds_with_bank(): void
    {
        $dto = PaymentRequestDTO::fromArray($this->validData([
            'channel' => PaymentRequestDTO::CHANNEL_VA,
            'va_bank' => 'BCA',
        ]));

        $this->assertSame('BCA', $dto->vaBank);
    }

    public function test_to_array_returns_all_fields(): void
    {
        $dto = PaymentRequestDTO::fromArray($this->validData());
        $arr = $dto->toArray();

        $this->assertArrayHasKey('order_id', $arr);
        $this->assertArrayHasKey('amount', $arr);
        $this->assertArrayHasKey('channel', $arr);
        $this->assertArrayHasKey('customer_name', $arr);
        $this->assertArrayHasKey('customer_phone', $arr);
        $this->assertArrayHasKey('customer_email', $arr);
    }

    public function test_all_supported_channels_are_valid(): void
    {
        foreach (PaymentRequestDTO::SUPPORTED_CHANNELS as $channel) {
            $extra = $channel === PaymentRequestDTO::CHANNEL_VA
                ? ['va_bank' => 'BNI']
                : [];

            $dto = PaymentRequestDTO::fromArray($this->validData(array_merge(['channel' => $channel], $extra)));

            $this->assertSame($channel, $dto->channel);
        }
    }
}
