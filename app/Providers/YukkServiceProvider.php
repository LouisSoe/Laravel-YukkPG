<?php

namespace App\Providers;

use App\Services\Payment\YukkHttpClient;
use App\Services\Payment\YukkPaymentService;
use App\Services\Payment\YukkTokenManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

class YukkServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(YukkHttpClient::class, function ($app) {
            return new YukkHttpClient(
                config('yukk'),
                $app->make(LoggerInterface::class),
            );
        });

        $this->app->singleton(YukkTokenManager::class, function ($app) {
            return new YukkTokenManager(
                $app->make(YukkHttpClient::class),
                Cache::store(),
                $app->make(LoggerInterface::class),
            );
        });

        $this->app->singleton(YukkPaymentService::class, function ($app) {
            return new YukkPaymentService(
                $app->make(YukkTokenManager::class),
                $app->make(YukkHttpClient::class),
                config('yukk'),
                $app->make(LoggerInterface::class),
            );
        });
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__ . '/../../config/yukk.php' => config_path('yukk.php'),
        ], 'yukk-config');
    }
}
