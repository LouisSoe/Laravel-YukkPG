# YUKK Payment Gateway — Laravel 11 Integration

Integrasi **YUKK Payment Gateway** untuk Laravel 11 dengan dukungan OVO, QRIS, Virtual Account, dan Credit Card. Dilengkapi unit test dan integration test.

---

## Struktur File

```
app/
├── Http/
│   ├── Controllers/PaymentController.php
│   └── Requests/CreatePaymentRequest.php
├── Models/Payment.php
├── Providers/YukkServiceProvider.php
└── Services/Payment/
    ├── DTOs/
    │   ├── PaymentRequestDTO.php      # Input DTO + validasi channel/amount
    │   ├── PaymentResponseDTO.php     # Output DTO dari gateway
    │   └── YukkTokenDTO.php           # OAuth2 token + expiry check
    ├── Exceptions/
    │   ├── YukkAuthException.php
    │   └── YukkPaymentException.php
    ├── YukkHttpClient.php             # HTTP layer (fetchToken, post, get)
    ├── YukkTokenManager.php           # Cache token, auto-refresh
    └── YukkPaymentService.php         # Core: createPayment, checkStatus, verifyWebhook

config/yukk.php
database/
├── factories/PaymentFactory.php
└── migrations/..._create_payments_table.php
routes/payment.php

tests/
├── Unit/Services/
│   ├── YukkTokenDTOTest.php
│   ├── PaymentRequestDTOTest.php
│   ├── PaymentResponseDTOTest.php
│   └── YukkTokenManagerTest.php
│   └── YukkPaymentServiceTest.php
└── Integration/
    ├── YukkHttpClientTest.php         # Http::fake network test
    ├── PaymentControllerTest.php      # Full HTTP + DB test
    └── YukkPaymentFlowTest.php        # End-to-end service flow
```

---

## Setup

### 1. Daftarkan ServiceProvider

Di `bootstrap/providers.php` (Laravel 11):

```php
return [
    App\Providers\AppServiceProvider::class,
    App\Providers\YukkServiceProvider::class,  // tambahkan ini
];
```

### 2. Environment Variables

```dotenv
YUKK_ENVIRONMENT=sandbox
YUKK_CLIENT_ID=bdd79914-832e-3fd5-9bac-11be9d90aa92
YUKK_CLIENT_SECRET=CxZ4PNfYPRDT3efwX2ErbWvnGiqGu28WSSvdHo5r
YUKK_MID="PG Sandbox 49197"
YUKK_NOTIFICATION_URL="${APP_URL}/payment/webhook"
YUKK_CALLBACK_URL="${APP_URL}/payment/callback"
```

### 3. Daftarkan Routes

Di `bootstrap/app.php`:

```php
->withRouting(
    web: __DIR__.'/../routes/web.php',
    then: function () {
        Route::middleware('api')
            ->prefix('api')
            ->group(base_path('routes/payment.php'));
    },
)
```

Atau di `routes/api.php`:

```php
require __DIR__.'/payment.php';
```

### 4. Jalankan Migrasi

```bash
php artisan migrate
```

---

## Penggunaan

### Membuat Pembayaran

```php
use App\Services\Payment\DTOs\PaymentRequestDTO;
use App\Services\Payment\YukkPaymentService;

$service = app(YukkPaymentService::class);

// QRIS
$response = $service->createPayment(PaymentRequestDTO::fromArray([
    'order_id'       => 'ORDER-001',
    'amount'         => 75000,
    'channel'        => PaymentRequestDTO::CHANNEL_QRIS,
    'customer_name'  => 'Budi Santoso',
    'customer_phone' => '081234567890',
    'customer_email' => 'budi@example.com',
]));

// Virtual Account
$response = $service->createPayment(PaymentRequestDTO::fromArray([
    ...
    'channel' => PaymentRequestDTO::CHANNEL_VA,
    'va_bank' => 'BCA',    // BCA, BNI, BRI, MANDIRI, PERMATA
]));
```

### REST API

| Method | Endpoint                     | Deskripsi                    |
|--------|------------------------------|------------------------------|
| POST   | `/payment/create`            | Buat pembayaran baru         |
| GET    | `/payment/{orderId}/status`  | Cek status pembayaran        |
| POST   | `/payment/webhook`           | YUKK server notification     |
| GET    | `/payment/callback`          | Browser redirect (CC)        |

**Request body `POST /payment/create`:**

```json
{
  "order_id":       "ORDER-001",
  "amount":         75000,
  "channel":        "qris",
  "customer_name":  "Budi Santoso",
  "customer_phone": "081234567890",
  "customer_email": "budi@example.com",
  "va_bank":        "BCA",
  "description":    "Pembayaran order #001"
}
```

---

## Channel yang Didukung

| Channel        | Konstanta                            | Timeout    |
|----------------|--------------------------------------|------------|
| OVO            | `PaymentRequestDTO::CHANNEL_OVO`         | 60 detik   |
| QRIS           | `PaymentRequestDTO::CHANNEL_QRIS`        | 10 menit   |
| Virtual Account| `PaymentRequestDTO::CHANNEL_VA`          | 24 jam     |
| Credit Card    | `PaymentRequestDTO::CHANNEL_CREDIT_CARD` | 5.5 menit  |

---

## Menjalankan Test

```bash
# Semua test
php artisan test

# Hanya unit test
php artisan test --testsuite=Unit

# Hanya integration test
php artisan test --testsuite=Integration

# Dengan coverage
php artisan test --coverage
```

---

## Flow Arsitektur

```
Request → CreatePaymentRequest (validasi)
        → PaymentController (DB transaction)
        → YukkPaymentService (business logic)
          ├─ YukkTokenManager (getToken / cache)
          │   └─ YukkHttpClient → POST /v1/auth/token
          └─ YukkHttpClient → POST /v1/payment/{channel}
        → PaymentResponseDTO (wraps response)
        → Payment::update (simpan hasil)
        → JSON Response
```

---

## Keamanan Webhook

YUKK mengirim signature di header `X-YUKK-Signature`. Verifikasi dilakukan menggunakan HMAC-SHA256:

```php
$isValid = $paymentService->verifyWebhookSignature($payload, $signature);
```

Token OAuth2 di-cache otomatis dengan buffer 60 detik sebelum expired. Jika token expired di tengah request, `callWithRetry()` akan clear cache dan fetch ulang sekali.
