<?php

namespace MohamedSaad\PaymentGateways\Contracts;

use Illuminate\Http\Request;
use MohamedSaad\PaymentGateways\DTOs\CheckoutResponseDTO;
use MohamedSaad\PaymentGateways\DTOs\PaymentRequestDTO;
use MohamedSaad\PaymentGateways\DTOs\PaymentStatusDTO;
use MohamedSaad\PaymentGateways\DTOs\RefundResponseDTO;
use MohamedSaad\PaymentGateways\DTOs\WebhookResultDTO;

interface PaymentGatewayContract
{
    /**
     * Create a checkout / payment session and return a redirect URL (or reference code).
     */
    public function createCheckout(PaymentRequestDTO $request): CheckoutResponseDTO;

    /**
     * Verify / fetch the current status of a transaction from the gateway API.
     */
    public function verifyPayment(string $reference): PaymentStatusDTO;

    /**
     * Refund a transaction, fully or partially.
     */
    public function refund(string $transactionId, ?float $amount = null): RefundResponseDTO;

    /**
     * Validate and parse an incoming webhook/callback request into a unified DTO.
     */
    public function handleWebhook(Request $request): WebhookResultDTO;

    /**
     * Unique driver key, e.g. "paymob", "myfatoorah", "tabby", "tamara".
     */
    public function name(): string;
}
