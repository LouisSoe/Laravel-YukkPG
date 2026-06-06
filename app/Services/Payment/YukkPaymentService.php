<?php

namespace App\Services\Payment;

use App\Services\Payment\DTOs\PaymentRequestDTO;
use App\Services\Payment\DTOs\PaymentResponseDTO;
use App\Services\Payment\Exceptions\YukkAuthException;
use App\Services\Payment\Exceptions\YukkPaymentException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

class YukkPaymentService
{
    public function __construct(
        private readonly YukkTokenManager $tokenManager,
        private readonly YukkHttpClient $httpClient,
        private readonly array $config,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {}

    // -------------------------------------------------------------------------
    // Public API
    // -------------------------------------------------------------------------

    /**
     * Create a payment session for any supported channel.
     *
     * @throws YukkPaymentException
     * @throws YukkAuthException
     */
    public function createPayment(PaymentRequestDTO $request): PaymentResponseDTO
    {
        return match ($request->channel) {
            PaymentRequestDTO::CHANNEL_OVO         => $this->createOvoPayment($request),
            PaymentRequestDTO::CHANNEL_QRIS        => $this->createQrisPayment($request),
            PaymentRequestDTO::CHANNEL_VA          => $this->createVirtualAccountPayment($request),
            PaymentRequestDTO::CHANNEL_CREDIT_CARD => $this->createCreditCardPayment($request),
            default                                => throw new YukkPaymentException("Unsupported channel: {$request->channel}", 'UNSUPPORTED_CHANNEL'),
        };
    }

    /**
     * Query payment status by order ID.
     *
     * @throws YukkAuthException
     */
    public function checkStatus(string $orderId): array
    {
        $token = $this->tokenManager->getToken();

        $response = $this->httpClient->get('/v1/payment/status', [
            'merchant_ref_no' => $orderId,
            'mid'             => $this->config['mid'],
        ], $token);

        $this->logger->info('YUKK: Status check', ['order_id' => $orderId, 'response' => $response]);

        return $response;
    }

    /**
     * Verify webhook signature from YUKK.
     */
    public function verifyWebhookSignature(array $payload, string $signature): bool
    {
        $secret = $this->config['client_secret'];
        $raw = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $expected = hash_hmac('sha256', $raw, $secret);

        return hash_equals($expected, $signature);
    }

    // -------------------------------------------------------------------------
    // Channel implementations
    // -------------------------------------------------------------------------

    private function createOvoPayment(PaymentRequestDTO $request): PaymentResponseDTO
    {
        $token = $this->tokenManager->getToken();
        $timeout = $this->config['timeout']['ovo'];

        $payload = $this->buildBasePayload($request);
        $payload['channel'] = 'OVO';
        $payload['customer_phone'] = $request->customerPhone;
        $payload['timeout'] = $timeout;

        $this->logger->info('YUKK: Creating OVO payment', ['order_id' => $request->orderId]);

        $raw = $this->callWithRetry(fn () => $this->httpClient->post('/v1/payment/ovo', $payload, $token));

        return PaymentResponseDTO::fromArray($raw, PaymentRequestDTO::CHANNEL_OVO);
    }

    private function createQrisPayment(PaymentRequestDTO $request): PaymentResponseDTO
    {
        $token = $this->tokenManager->getToken();
        $timeout = $this->config['timeout']['qris'];

        $payload = $this->buildBasePayload($request);
        $payload['channel'] = 'QRIS';
        $payload['timeout'] = $timeout;

        $this->logger->info('YUKK: Creating QRIS payment', ['order_id' => $request->orderId]);

        $raw = $this->callWithRetry(fn () => $this->httpClient->post('/v1/payment/qris', $payload, $token));

        return PaymentResponseDTO::fromArray($raw, PaymentRequestDTO::CHANNEL_QRIS);
    }

    private function createVirtualAccountPayment(PaymentRequestDTO $request): PaymentResponseDTO
    {
        $token = $this->tokenManager->getToken();
        $timeout = $this->config['timeout']['va'];

        $payload = $this->buildBasePayload($request);
        $payload['channel'] = 'VA';
        $payload['bank'] = strtoupper($request->vaBank);
        $payload['timeout'] = $timeout;

        $this->logger->info('YUKK: Creating VA payment', ['order_id' => $request->orderId, 'bank' => $request->vaBank]);

        $raw = $this->callWithRetry(fn () => $this->httpClient->post('/v1/payment/va', $payload, $token));

        return PaymentResponseDTO::fromArray($raw, PaymentRequestDTO::CHANNEL_VA);
    }

    private function createCreditCardPayment(PaymentRequestDTO $request): PaymentResponseDTO
    {
        $token = $this->tokenManager->getToken();
        $timeout = $this->config['timeout']['credit_card'];

        $payload = $this->buildBasePayload($request);
        $payload['channel'] = 'CREDIT_CARD';
        $payload['timeout'] = $timeout;
        $payload['callback_url'] = $this->config['callback_url'];

        $this->logger->info('YUKK: Creating Credit Card payment', ['order_id' => $request->orderId]);

        $raw = $this->callWithRetry(fn () => $this->httpClient->post('/v1/payment/credit-card', $payload, $token));

        return PaymentResponseDTO::fromArray($raw, PaymentRequestDTO::CHANNEL_CREDIT_CARD);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function buildBasePayload(PaymentRequestDTO $request): array
    {
        return [
            'mid'              => $this->config['mid'],
            'merchant_ref_no'  => $request->orderId,
            'amount'           => $request->amount,
            'customer_name'    => $request->customerName,
            'customer_phone'   => $request->customerPhone,
            'customer_email'   => $request->customerEmail,
            'description'      => $request->description ?? "Payment {$request->orderId}",
            'notification_url' => $this->config['notification_url'],
            'items'            => $request->items,
        ];
    }

    /**
     * Retry on auth errors (expired token) — max 1 retry.
     *
     * @throws YukkAuthException
     * @throws YukkPaymentException
     */
    private function callWithRetry(callable $fn): array
    {
        try {
            return $fn();
        } catch (YukkAuthException $e) {
            $this->logger->warning('YUKK: Auth error, refreshing token and retrying');
            $this->tokenManager->clearToken();
            $this->tokenManager->refreshToken();

            return $fn();
        } catch (\Throwable $e) {
            $this->logger->error('YUKK: Payment request failed', ['error' => $e->getMessage()]);
            throw new YukkPaymentException($e->getMessage(), 'REQUEST_FAILED', 0, $e);
        }
    }
}
