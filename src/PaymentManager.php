<?php

namespace MohamedSaad\PaymentGateways;

use Illuminate\Contracts\Foundation\Application;
use MohamedSaad\PaymentGateways\Contracts\PaymentGatewayContract;
use MohamedSaad\PaymentGateways\Drivers\MyFatoorahDriver;
use MohamedSaad\PaymentGateways\Drivers\PaymobDriver;
use MohamedSaad\PaymentGateways\Drivers\TabbyDriver;
use MohamedSaad\PaymentGateways\Drivers\TamaraDriver;
use MohamedSaad\PaymentGateways\Exceptions\PaymentGatewayException;

class PaymentManager
{
    /** @var array<string, PaymentGatewayContract> */
    protected array $resolved = [];

    /** @var array<string, string> driver key => FQCN */
    protected array $driverMap = [
        'paymob' => PaymobDriver::class,
        'myfatoorah' => MyFatoorahDriver::class,
        'tabby' => TabbyDriver::class,
        'tamara' => TamaraDriver::class,
    ];

    public function __construct(protected Application $app)
    {
    }

    /**
     * Start a fluent payment request against a given gateway.
     * e.g. Payment::via('tabby')->amount(150)->currency('SAR')->createCheckout();
     */
    public function via(?string $gateway = null): PendingPayment
    {
        $gateway ??= config('payment-gateways.default');

        return new PendingPayment($this->driver($gateway));
    }

    public function driver(?string $gateway = null): PaymentGatewayContract
    {
        $gateway ??= config('payment-gateways.default');

        if (isset($this->resolved[$gateway])) {
            return $this->resolved[$gateway];
        }

        // Allow custom drivers registered at runtime via extend()
        $config = config("payment-gateways.gateways.{$gateway}");

        if ($config === null) {
            throw PaymentGatewayException::invalidGateway($gateway);
        }

        $class = $config['driver'] ?? $this->driverMap[$gateway] ?? null;

        if ($class === null) {
            throw PaymentGatewayException::invalidGateway($gateway);
        }

        return $this->resolved[$gateway] = $this->app->make($class, ['config' => $config]);
    }

    /**
     * Register a custom driver at runtime, e.g. Payment::extend('fawry', FawryDriver::class);
     */
    public function extend(string $gateway, string $driverClass): void
    {
        $this->driverMap[$gateway] = $driverClass;
    }
}
