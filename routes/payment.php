<?php

use App\Http\Controllers\PaymentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| YUKK Payment Gateway Routes
|--------------------------------------------------------------------------
*/

Route::prefix('payment')->group(function () {

    // Create a new payment session
    Route::post('/create', [PaymentController::class, 'create'])
        ->name('payment.create');

    // Check payment status
    Route::get('/{orderId}/status', [PaymentController::class, 'status'])
        ->name('payment.status')
        ->where('orderId', '[A-Za-z0-9_\-]+');

    // YUKK server-to-server webhook (no CSRF)
    Route::post('/webhook', [PaymentController::class, 'webhook'])
        ->name('payment.webhook')
        ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class]);

    // Browser callback after Credit Card payment
    Route::get('/callback', [PaymentController::class, 'callback'])
        ->name('payment.callback');
});
