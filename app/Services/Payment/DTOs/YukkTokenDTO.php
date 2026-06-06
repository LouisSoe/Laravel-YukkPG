<?php

namespace App\Services\Payment\DTOs;

class YukkTokenDTO
{
    public function __construct(
        public readonly string $accessToken,
        public readonly string $tokenType,
        public readonly int $expiresIn,
        public readonly string $scope,
        public readonly \DateTimeImmutable $expiresAt,
    ) {}

    public static function fromArray(array $data): self
    {
        $expiresIn = $data['expiresIn'] ?? $data['expires_in'] ?? 3600;

        return new self(
            accessToken: $data['accessToken'] ?? $data['access_token'],
            tokenType: $data['tokenType'] ?? $data['token_type'] ?? 'Bearer',
            expiresIn: (int) $expiresIn,
            scope: $data['scope'] ?? '',
            expiresAt: new \DateTimeImmutable('+' . $expiresIn . ' seconds'),
        );
    }

    public function isExpired(): bool
    {
        return new \DateTimeImmutable() >= $this->expiresAt;
    }
}
