<?php

namespace App\Services\Payment;

use App\Services\Payment\DTOs\YukkTokenDTO;
use App\Services\Payment\Exceptions\YukkAuthException;
use Illuminate\Contracts\Cache\Repository as Cache;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

class YukkTokenManager
{
    private const CACHE_KEY = 'yukk_access_token';
    // Refresh 60 seconds before actual expiry
    private const BUFFER_SECONDS = 60;

    public function __construct(
        private readonly YukkHttpClient $httpClient,
        private readonly Cache $cache,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {}

    /**
     * Get a valid access token, fetching a new one if expired or missing.
     *
     * @throws YukkAuthException
     */
    public function getToken(): string
    {
        $cached = $this->cache->get(self::CACHE_KEY);

        if ($cached instanceof YukkTokenDTO && ! $cached->isExpired()) {
            return $cached->accessToken;
        }

        return $this->refreshToken();
    }

    /**
     * Force fetch a fresh token and cache it.
     *
     * @throws YukkAuthException
     */
    public function refreshToken(): string
    {
        $this->logger->info('YUKK: Fetching new access token');

        $data = $this->httpClient->fetchToken();
        $dto = YukkTokenDTO::fromArray($data);

        $ttl = max(0, $dto->expiresIn - self::BUFFER_SECONDS);
        $this->cache->put(self::CACHE_KEY, $dto, $ttl);

        $this->logger->info('YUKK: Token cached', ['expires_in' => $dto->expiresIn]);

        return $dto->accessToken;
    }

    /**
     * Clear the cached token (e.g. on auth errors).
     */
    public function clearToken(): void
    {
        $this->cache->forget(self::CACHE_KEY);
    }
}
