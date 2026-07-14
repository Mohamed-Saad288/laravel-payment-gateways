<?php

namespace MohamedSaad\PaymentGateways;

use Illuminate\Support\ServiceProvider;

class PaymentGatewaysServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/payment-gateways.php', 'payment-gateways');

        $this->app->singleton('payment-gateways', function ($app) {
            return new PaymentManager($app);
        });

        $this->app->alias('payment-gateways', PaymentManager::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/payment-gateways.php' => config_path('payment-gateways.php'),
            ], 'payment-gateways-config');

            $this->publishes([
                __DIR__ . '/../database/migrations/create_payment_gateway_transactions_table.php.stub'
                    => database_path('migrations/' . date('Y_m_d_His', time()) . '_create_payment_gateway_transactions_table.php'),
            ], 'payment-gateways-migrations');
        }

        $this->loadRoutesFrom(__DIR__ . '/../routes/webhooks.php');
    }
}
