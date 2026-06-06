<?php

namespace Tests\Unit\Services;

use App\Services\Payment\DTOs\YukkTokenDTO;
use App\Services\Payment\Exceptions\YukkAuthException;
use App\Services\Payment\YukkHttpClient;
use App\Services\Payment\YukkTokenManager;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class YukkTokenManagerTest extends TestCase
{
    private YukkHttpClient&MockObject $httpClient;
    private Repository $cache;
    private YukkTokenManager $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->httpClient = $this->createMock(YukkHttpClient::class);
        $this->cache      = new Repository(new ArrayStore());
        $this->manager    = new YukkTokenManager($this->httpClient, $this->cache);
    }

    public function test_get_token_fetches_when_cache_empty(): void
    {
        $this->httpClient
            ->expects($this->once())
            ->method('fetchToken')
            ->willReturn([
                'access_token' => 'fresh_token',
                'token_type'   => 'Bearer',
                'expires_in'   => 3600,
                'scope'        => 'yukk.payment-gateway',
            ]);

        $token = $this->manager->getToken();

        $this->assertSame('fresh_token', $token);
    }

    public function test_get_token_returns_cached_when_valid(): void
    {
        // Seed cache with a valid token
        $dto = YukkTokenDTO::fromArray([
            'access_token' => 'cached_token',
            'token_type'   => 'Bearer',
            'expires_in'   => 3600,
            'scope'        => '',
        ]);
        $this->cache->put('yukk_access_token', $dto, 3540);

        // httpClient should NOT be called
        $this->httpClient->expects($this->never())->method('fetchToken');

        $token = $this->manager->getToken();

        $this->assertSame('cached_token', $token);
    }

    public function test_refresh_token_stores_in_cache(): void
    {
        $this->httpClient
            ->method('fetchToken')
            ->willReturn([
                'access_token' => 'new_token',
                'token_type'   => 'Bearer',
                'expires_in'   => 1800,
                'scope'        => '',
            ]);

        $this->manager->refreshToken();

        $cached = $this->cache->get('yukk_access_token');
        $this->assertInstanceOf(YukkTokenDTO::class, $cached);
        $this->assertSame('new_token', $cached->accessToken);
    }

    public function test_clear_token_removes_cache(): void
    {
        $dto = YukkTokenDTO::fromArray([
            'access_token' => 'to_clear',
            'token_type'   => 'Bearer',
            'expires_in'   => 3600,
            'scope'        => '',
        ]);
        $this->cache->put('yukk_access_token', $dto, 3600);

        $this->manager->clearToken();

        $this->assertNull($this->cache->get('yukk_access_token'));
    }

    public function test_it_propagates_auth_exception(): void
    {
        $this->httpClient
            ->method('fetchToken')
            ->willThrowException(new YukkAuthException('Auth failed'));

        $this->expectException(YukkAuthException::class);

        $this->manager->getToken();
    }
}
