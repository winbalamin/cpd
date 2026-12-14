<?php

namespace App\Providers;

use App\Services\SesClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(SesClient::class, function (): SesClient {
            $config = config('services.ses');

            return new SesClient(
                $config['key'] ?? null,
                $config['secret'] ?? null,
                $config['token'] ?? null,
                $config['region'] ?? 'us-east-1',
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
