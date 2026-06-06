<?php

namespace App\Services\Payment;

use App\Services\Payment\Exceptions\YukkAuthException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

class YukkHttpClient
{
    private string $baseUrl;

    public function __construct(
        private readonly array $config,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
        $env = $config['environment'] ?? 'sandbox';
        $this->baseUrl = $config['base_url'][$env];
    }

    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    /**
     * Fetch OAuth2 access token using client_credentials grant.
     *
     * @throws YukkAuthException
     */
    public function fetchToken(): array
    {
        $timestamp = gmdate('Y-m-d\TH:i:s\Z');
        $clientId = $this->config['client_id'];
        
        $stringToSign = $clientId . '|' . $timestamp;
        $privateKey = $this->config['private_key'] ?? '';
        
        $signature = '';
        if (!empty($privateKey)) {
            openssl_sign($stringToSign, $signature, $privateKey, OPENSSL_ALGO_SHA256);
            $signature = base64_encode($signature);
        }

        $response = $this->client()->withHeaders([
            'X-TIMESTAMP'  => $timestamp,
            'X-CLIENT-KEY' => $clientId,
            'X-SIGNATURE'  => $signature,
        ])->post('/auth/openapi/v1.0/access-token/b2b', [
            'grantType' => 'client_credentials',
        ]);

        if (! $response->successful()) {
            $this->logger->error('YUKK auth failed', [
                'status' => $response->status(),
                'body'   => $response->body(),
            ]);

            throw new YukkAuthException('YUKK OAuth token request failed: ' . $response->body());
        }

        return $response->json();
    }

    /**
     * POST to a YUKK API endpoint with Bearer token.
     */
    public function post(string $endpoint, array $payload, string $token): array
    {
        $response = $this->client()
            ->withToken($token)
            ->post($endpoint, $payload);

        $this->logger->info('YUKK API response', [
            'endpoint' => $endpoint,
            'status'   => $response->status(),
            'body'     => $response->json(),
        ]);

        if ($response->serverError()) {
            throw new \RuntimeException("YUKK API server error on {$endpoint}: " . $response->body());
        }

        return $response->json() ?? [];
    }

    /**
     * GET from a YUKK API endpoint with Bearer token.
     */
    public function get(string $endpoint, array $query, string $token): array
    {
        $response = $this->client()
            ->withToken($token)
            ->get($endpoint, $query);

        if ($response->serverError()) {
            throw new \RuntimeException("YUKK API server error on {$endpoint}: " . $response->body());
        }

        return $response->json() ?? [];
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->timeout(30)
            ->acceptJson()
            ->withHeaders(['Content-Type' => 'application/json']);
    }
}
