<?php

use Illuminate\Support\Facades\Route;
use MohamedSaad\PaymentGateways\Http\Controllers\WebhookController;

Route::post(
    config('payment-gateways.webhook_path', 'payment-webhooks') . '/{gateway}',
    [WebhookController::class, 'handle']
)
    ->middleware(config('payment-gateways.webhook_middleware', ['api']))
    ->name('payment-gateways.webhook');
