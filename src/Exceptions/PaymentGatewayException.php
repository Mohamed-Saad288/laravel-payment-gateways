<?php

namespace MohamedSaad\PaymentGateways\Exceptions;

use Exception;

class PaymentGatewayException extends Exception
{
    public static function invalidGateway(string $gateway): self
    {
        return new self("Payment gateway [{$gateway}] is not registered. Check config/payment-gateways.php.");
    }

    public static function requestFailed(string $gateway, string $message): self
    {
        return new self("[{$gateway}] request failed: {$message}");
    }

    public static function invalidWebhookSignature(string $gateway): self
    {
        return new self("[{$gateway}] webhook signature verification failed.");
    }

    public static function missingConfig(string $gateway, string $key): self
    {
        return new self("[{$gateway}] is missing required config key [{$key}].");
    }

    public static function invalidRequest(string $gateway, string $message): self
    {
        return new self("[{$gateway}] invalid payment request: {$message}");
    }
}
