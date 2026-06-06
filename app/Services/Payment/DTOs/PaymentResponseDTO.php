<?php

namespace App\Services\Payment\DTOs;

class PaymentResponseDTO
{
    public function __construct(
        public readonly bool $success,
        public readonly string $orderId,
        public readonly string $channel,
        public readonly int $amount,
        public readonly string $status,
        public readonly ?string $paymentUrl = null,
        public readonly ?string $vaNumber = null,
        public readonly ?string $qrisImageUrl = null,
        public readonly ?string $sessionId = null,
        public readonly ?int $expiredAt = null,
        public readonly ?string $errorCode = null,
        public readonly ?string $errorMessage = null,
        public readonly array $rawResponse = [],
    ) {}

    public static function fromArray(array $data, string $channel): self
    {
        $success = isset($data['error_code'])
            ? $data['error_code'] === '00' || $data['error_code'] === '0'
            : true;

        return new self(
            success: $success,
            orderId: $data['order_id'] ?? $data['merchant_ref_no'] ?? '',
            channel: $channel,
            amount: isset($data['amount']) ? (int) $data['amount'] : 0,
            status: $data['status'] ?? ($success ? 'pending' : 'failed'),
            paymentUrl: $data['payment_url'] ?? $data['web_url'] ?? null,
            vaNumber: $data['va_number'] ?? null,
            qrisImageUrl: $data['qris_image_url'] ?? $data['qris_url'] ?? null,
            sessionId: $data['session_id'] ?? null,
            expiredAt: isset($data['expired_at']) ? (int) $data['expired_at'] : null,
            errorCode: $data['error_code'] ?? null,
            errorMessage: $data['error_message'] ?? $data['message'] ?? null,
            rawResponse: $data,
        );
    }

    public static function failure(string $orderId, string $channel, int $amount, string $errorCode, string $errorMessage): self
    {
        return new self(
            success: false,
            orderId: $orderId,
            channel: $channel,
            amount: $amount,
            status: 'failed',
            errorCode: $errorCode,
            errorMessage: $errorMessage,
        );
    }

    public function toArray(): array
    {
        return [
            'success'        => $this->success,
            'order_id'       => $this->orderId,
            'channel'        => $this->channel,
            'amount'         => $this->amount,
            'status'         => $this->status,
            'payment_url'    => $this->paymentUrl,
            'va_number'      => $this->vaNumber,
            'qris_image_url' => $this->qrisImageUrl,
            'session_id'     => $this->sessionId,
            'expired_at'     => $this->expiredAt,
            'error_code'     => $this->errorCode,
            'error_message'  => $this->errorMessage,
        ];
    }
}
