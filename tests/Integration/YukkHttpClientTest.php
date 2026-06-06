<?php

namespace Tests\Integration;

use App\Services\Payment\Exceptions\YukkAuthException;
use App\Services\Payment\YukkHttpClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class YukkHttpClientTest extends TestCase
{
    private array $config = [
        'environment'   => 'sandbox',
        'base_url'      => [
            'sandbox'    => 'https://dev.api.yukkpay.com',
            'production' => 'https://api.yukkpay.com',
        ],
        'client_id'     => 'test-client-id',
        'client_secret' => 'test-client-secret',
        'scope'         => 'yukk.payment-gateway',
    ];

    private function client(): YukkHttpClient
    {
        return new YukkHttpClient($this->config);
    }

    public function test_fetch_token_returns_token_data(): void
    {
        Http::fake([
            'dev.api.yukkpay.com/auth/openapi/v1.0/access-token/b2b' => Http::response([
                'accessToken' => 'mock_token_xyz',
                'tokenType'   => 'Bearer',
                'expiresIn'   => 3600,
            ], 200),
        ]);

        $data = $this->client()->fetchToken();

        $this->assertSame('mock_token_xyz', $data['accessToken']);
        $this->assertSame(3600, $data['expiresIn']);
    }

    public function test_fetch_token_sends_correct_credentials(): void
    {
        Http::fake([
            'dev.api.yukkpay.com/auth/openapi/v1.0/access-token/b2b' => Http::response([
                'accessToken' => 'token',
                'expiresIn'   => 3600,
            ], 200),
        ]);

        $this->client()->fetchToken();

        Http::assertSent(function (Request $request) {
            return str_contains($request->url(), '/auth/openapi/v1.0/access-token/b2b')
                && $request->hasHeader('X-TIMESTAMP')
                && $request->hasHeader('X-CLIENT-KEY', 'test-client-id')
                && $request->hasHeader('X-SIGNATURE')
                && $request['grantType'] === 'client_credentials';
        });
    }

    public function test_fetch_token_throws_on_failure(): void
    {
        Http::fake([
            'dev.api.yukkpay.com/auth/openapi/v1.0/access-token/b2b' => Http::response(['error' => 'unauthorized'], 401),
        ]);

        $this->expectException(YukkAuthException::class);

        $this->client()->fetchToken();
    }

    public function test_post_sends_bearer_token(): void
    {
        Http::fake([
            'dev.api.yukkpay.com/v1/payment/qris' => Http::response([
                'error_code' => '00',
                'order_id'   => 'X',
            ], 200),
        ]);

        $this->client()->post('/v1/payment/qris', ['amount' => 50000], 'bearer_abc');

        Http::assertSent(function (Request $request) {
            return $request->hasHeader('Authorization', 'Bearer bearer_abc');
        });
    }

    public function test_post_throws_on_server_error(): void
    {
        Http::fake([
            'dev.api.yukkpay.com/*' => Http::response('Internal Server Error', 500),
        ]);

        $this->expectException(\RuntimeException::class);

        $this->client()->post('/v1/payment/qris', [], 'token');
    }

    public function test_get_sends_query_params(): void
    {
        Http::fake([
            'dev.api.yukkpay.com/v1/payment/status*' => Http::response([
                'status' => 'PENDING',
            ], 200),
        ]);

        $result = $this->client()->get('/v1/payment/status', ['merchant_ref_no' => 'ORDER-X'], 'bearer_abc');

        $this->assertSame('PENDING', $result['status']);

        Http::assertSent(function (Request $request) {
            return str_contains($request->url(), 'merchant_ref_no=ORDER-X');
        });
    }

    public function test_base_url_reflects_environment(): void
    {
        $sandboxClient = new YukkHttpClient(array_merge($this->config, ['environment' => 'sandbox']));
        $prodClient    = new YukkHttpClient(array_merge($this->config, ['environment' => 'production']));

        $this->assertSame('https://dev.api.yukkpay.com', $sandboxClient->getBaseUrl());
        $this->assertSame('https://api.yukkpay.com', $prodClient->getBaseUrl());
    }
}
