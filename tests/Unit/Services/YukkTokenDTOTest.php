<?php

namespace Tests\Unit\Services;

use App\Services\Payment\DTOs\YukkTokenDTO;
use PHPUnit\Framework\TestCase;

class YukkTokenDTOTest extends TestCase
{
    public function test_it_creates_from_array(): void
    {
        $data = [
            'access_token' => 'test_token_123',
            'token_type'   => 'Bearer',
            'expires_in'   => 3600,
            'scope'        => 'yukk.payment-gateway',
        ];

        $dto = YukkTokenDTO::fromArray($data);

        $this->assertSame('test_token_123', $dto->accessToken);
        $this->assertSame('Bearer', $dto->tokenType);
        $this->assertSame(3600, $dto->expiresIn);
        $this->assertSame('yukk.payment-gateway', $dto->scope);
    }

    public function test_token_is_not_expired_when_fresh(): void
    {
        $dto = YukkTokenDTO::fromArray([
            'access_token' => 'abc',
            'token_type'   => 'Bearer',
            'expires_in'   => 3600,
            'scope'        => '',
        ]);

        $this->assertFalse($dto->isExpired());
    }

    public function test_token_is_expired_with_zero_expiry(): void
    {
        $dto = YukkTokenDTO::fromArray([
            'access_token' => 'abc',
            'token_type'   => 'Bearer',
            'expires_in'   => 0,
            'scope'        => '',
        ]);

        $this->assertTrue($dto->isExpired());
    }

    public function test_it_uses_bearer_as_default_token_type(): void
    {
        $dto = YukkTokenDTO::fromArray([
            'access_token' => 'xyz',
            'expires_in'   => 1800,
            'scope'        => '',
        ]);

        $this->assertSame('Bearer', $dto->tokenType);
    }
}
