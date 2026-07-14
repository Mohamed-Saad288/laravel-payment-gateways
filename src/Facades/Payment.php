<?php

namespace MohamedSaad\PaymentGateways\Facades;

use Illuminate\Support\Facades\Facade;
use MohamedSaad\PaymentGateways\PendingPayment;

/**
 * @method static PendingPayment via(?string $gateway = null)
 * @method static \MohamedSaad\PaymentGateways\Contracts\PaymentGatewayContract driver(?string $gateway = null)
 * @method static void extend(string $gateway, string $driverClass)
 *
 * @see \MohamedSaad\PaymentGateways\PaymentManager
 */
class Payment extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'payment-gateways';
    }
}
