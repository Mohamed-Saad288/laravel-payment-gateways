<?php

namespace MohamedSaad\PaymentGateways\Facades;

use MohamedSaad\PaymentGateways\DTOs\CheckoutResponseDTO;
use MohamedSaad\PaymentGateways\DTOs\PaymentStatusDTO;
use MohamedSaad\PaymentGateways\DTOs\RefundResponseDTO;
use MohamedSaad\PaymentGateways\PendingPayment;

/**
 * @method static PendingPayment amount(float $amount)
 * @method static PendingPayment currency(string $currency)
 * @method static PendingPayment customer(mixed $customer)
 * @method static PendingPayment items(array $items)
 * @method static PendingPayment callback(string $successUrl, ?string $cancelUrl = null, ?string $failureUrl = null)
 * @method static PendingPayment orderReference(string $reference)
 * @method static PendingPayment meta(array $meta)
 * @method static CheckoutResponseDTO createCheckout()
 * @method static PaymentStatusDTO verifyPayment(string $reference)
 * @method static PaymentStatusDTO capture(string $paymentId, float $amount)
 * @method static RefundResponseDTO refund(string $transactionId, ?float $amount = null)
 * @method static array registerWebhook(string $url, ?array $header = null, ?string $merchantCode = null)
 * @method static array createWebhook(string $url, ?array $header = null, ?string $merchantCode = null)
 */
class Tabby extends GatewayFacade
{
    protected static function gatewayName(): string
    {
        return 'tabby';
    }
}
