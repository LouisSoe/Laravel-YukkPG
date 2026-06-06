<?php

namespace App\Services\Payment\DTOs;

use InvalidArgumentException;

class PaymentRequestDTO
{
    public const CHANNEL_OVO         = 'ovo';
    public const CHANNEL_QRIS        = 'qris';
    public const CHANNEL_VA          = 'virtual_account';
    public const CHANNEL_CREDIT_CARD = 'credit_card';

    public const SUPPORTED_CHANNELS = [
        self::CHANNEL_OVO,
        self::CHANNEL_QRIS,
        self::CHANNEL_VA,
        self::CHANNEL_CREDIT_CARD,
    ];

    public function __construct(
        public readonly string $orderId,
        public readonly int $amount,
        public readonly string $channel,
        public readonly string $customerName,
        public readonly string $customerPhone,
        public readonly string $customerEmail,
        public readonly ?string $vaBank = null,
        public readonly ?string $description = null,
        public readonly array $items = [],
    ) {
        if (! in_array($channel, self::SUPPORTED_CHANNELS)) {
            throw new InvalidArgumentException("Unsupported payment channel: {$channel}");
        }

        if ($amount <= 0) {
            throw new InvalidArgumentException('Amount must be greater than 0');
        }

        if ($channel === self::CHANNEL_VA && empty($vaBank)) {
            throw new InvalidArgumentException('VA Bank is required for virtual account channel');
        }
    }

    public static function fromArray(array $data): self
    {
        return new self(
            orderId: $data['order_id'],
            amount: (int) $data['amount'],
            channel: $data['channel'],
            customerName: $data['customer_name'],
            customerPhone: $data['customer_phone'],
            customerEmail: $data['customer_email'],
            vaBank: $data['va_bank'] ?? null,
            description: $data['description'] ?? null,
            items: $data['items'] ?? [],
        );
    }

    public function toArray(): array
    {
        return [
            'order_id'       => $this->orderId,
            'amount'         => $this->amount,
            'channel'        => $this->channel,
            'customer_name'  => $this->customerName,
            'customer_phone' => $this->customerPhone,
            'customer_email' => $this->customerEmail,
            'va_bank'        => $this->vaBank,
            'description'    => $this->description,
            'items'          => $this->items,
        ];
    }
}
