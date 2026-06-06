<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreatePaymentRequest;
use App\Models\Payment;
use App\Services\Payment\DTOs\PaymentRequestDTO;
use App\Services\Payment\Exceptions\YukkAuthException;
use App\Services\Payment\Exceptions\YukkPaymentException;
use App\Services\Payment\YukkPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentController extends Controller
{
    public function __construct(private readonly YukkPaymentService $paymentService) {}

    /**
     * POST /payment/create
     */
    public function create(CreatePaymentRequest $request): JsonResponse
    {
        try {
            $dto = PaymentRequestDTO::fromArray($request->validated());

            $response = DB::transaction(function () use ($dto) {
                $payment = Payment::create([
                    'order_id'    => $dto->orderId,
                    'amount'      => $dto->amount,
                    'channel'     => $dto->channel,
                    'status'      => 'pending',
                    'customer_name'  => $dto->customerName,
                    'customer_phone' => $dto->customerPhone,
                    'customer_email' => $dto->customerEmail,
                    'description' => $dto->description,
                ]);

                $result = $this->paymentService->createPayment($dto);

                if ($result->success) {
                    $payment->update([
                        'session_id'    => $result->sessionId,
                        'payment_url'   => $result->paymentUrl,
                        'va_number'     => $result->vaNumber,
                        'expired_at'    => $result->expiredAt
                            ? \Carbon\Carbon::createFromTimestamp($result->expiredAt)
                            : null,
                        'gateway_response' => $result->rawResponse,
                    ]);
                } else {
                    $payment->update(['status' => 'failed']);
                }

                return $result;
            });

            if (! $response->success) {
                return response()->json([
                    'success' => false,
                    'message' => $response->errorMessage ?? 'Payment creation failed',
                    'error_code' => $response->errorCode,
                ], 422);
            }

            return response()->json([
                'success' => true,
                'data'    => $response->toArray(),
            ], 201);

        } catch (YukkAuthException $e) {
            Log::error('YUKK Auth error', ['message' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Payment gateway authentication failed. Please try again.',
            ], 503);

        } catch (YukkPaymentException $e) {
            Log::error('YUKK Payment error', ['message' => $e->getMessage(), 'code' => $e->getErrorCode()]);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'error_code' => $e->getErrorCode(),
            ], 422);

        } catch (\Throwable $e) {
            Log::error('Unexpected payment error', ['message' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);

            return response()->json([
                'success' => false,
                'message' => 'An unexpected error occurred.',
            ], 500);
        }
    }

    /**
     * GET /payment/{orderId}/status
     */
    public function status(string $orderId): JsonResponse
    {
        $payment = Payment::where('order_id', $orderId)->firstOrFail();

        try {
            $status = $this->paymentService->checkStatus($orderId);

            // Update local record if YUKK returns a conclusive status
            if (isset($status['status']) && in_array($status['status'], ['SUCCESS', 'FAILED', 'EXPIRED'])) {
                $payment->update([
                    'status' => strtolower($status['status']),
                    'gateway_response' => $status,
                ]);
            }

            return response()->json([
                'success'        => true,
                'local_status'   => $payment->fresh()->status,
                'gateway_status' => $status,
            ]);

        } catch (\Throwable $e) {
            Log::error('Status check failed', ['order_id' => $orderId, 'error' => $e->getMessage()]);

            return response()->json([
                'success'      => true,
                'local_status' => $payment->status,
                'gateway_status' => null,
                'note'         => 'Could not reach payment gateway',
            ]);
        }
    }

    /**
     * POST /payment/webhook  — YUKK server-to-server notification
     */
    public function webhook(Request $request): JsonResponse
    {
        $signature = $request->header('X-YUKK-Signature', '');
        $payload   = $request->all();

        if (! $this->paymentService->verifyWebhookSignature($payload, $signature)) {
            Log::warning('YUKK webhook: invalid signature', ['ip' => $request->ip()]);

            return response()->json(['message' => 'Invalid signature'], 401);
        }

        $orderId = $payload['merchant_ref_no'] ?? $payload['order_id'] ?? null;
        $status  = strtolower($payload['status'] ?? '');

        if ($orderId && $status) {
            $map = ['success' => 'success', 'failed' => 'failed', 'expired' => 'expired'];

            Payment::where('order_id', $orderId)->update([
                'status'           => $map[$status] ?? 'pending',
                'gateway_response' => $payload,
            ]);

            Log::info('YUKK webhook processed', ['order_id' => $orderId, 'status' => $status]);
        }

        return response()->json(['message' => 'OK']);
    }

    /**
     * GET /payment/callback  — browser redirect after CC payment
     */
    public function callback(Request $request): JsonResponse
    {
        $orderId = $request->query('order_id') ?? $request->query('merchant_ref_no');
        $status  = $request->query('status');

        return response()->json([
            'message'  => 'Callback received',
            'order_id' => $orderId,
            'status'   => $status,
        ]);
    }
}
