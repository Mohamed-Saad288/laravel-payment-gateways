<?php

namespace MohamedSaad\PaymentGateways\Facades;

use Illuminate\Support\Facades\Facade;
use MohamedSaad\PaymentGateways\PaymentManager;
use MohamedSaad\PaymentGateways\PendingPayment;

abstract class GatewayFacade extends Facade
{
    abstract protected static function gatewayName(): string;

    protected static function getFacadeAccessor(): string
    {
        return 'payment-gateways';
    }

    public static function __callStatic($method, $args)
    {
        /** @var PaymentManager $manager */
        $manager = app(static::getFacadeAccessor());

        if (method_exists(PendingPayment::class, $method)) {
            return $manager->via(static::gatewayName())->{$method}(...$args);
        }

        $driver = $manager->driver(static::gatewayName());

        if (method_exists($driver, $method)) {
            return $driver->{$method}(...$args);
        }

        return parent::__callStatic($method, $args);
    }
}
