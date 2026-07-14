<?php

namespace MohamedSaad\PaymentGateways;

use MohamedSaad\PaymentGateways\Contracts\PaymentGatewayContract;
use MohamedSaad\PaymentGateways\DTOs\CheckoutResponseDTO;
use MohamedSaad\PaymentGateways\DTOs\PaymentRequestDTO;

class PendingPayment
{
    protected float $amount = 0;
    protected string $currency = 'EGP';
    protected ?string $customerName = null;
    protected ?string $customerEmail = null;
    protected ?string $customerPhone = null;
    protected ?string $customerReference = null;
    protected array $items = [];
    protected ?string $successUrl = null;
    protected ?string $cancelUrl = null;
    protected ?string $failureUrl = null;
    protected ?string $orderReference = null;
    protected array $meta = [];

    public function __construct(protected PaymentGatewayContract $gateway)
    {
    }

    public function amount(float $amount): static
    {
        $this->amount = $amount;

        return $this;
    }

    public function currency(string $currency): static
    {
        $this->currency = strtoupper($currency);

        return $this;
    }

    /**
     * Accepts either an authenticatable model with name/email/phone accessors,
     * or an array of ['name' => ..., 'email' => ..., 'phone' => ..., 'reference' => ...]
     */
    public function customer(mixed $customer): static
    {
        if (is_array($customer)) {
            $this->customerName = $customer['name'] ?? null;
            $this->customerEmail = $customer['email'] ?? null;
            $this->customerPhone = $customer['phone'] ?? null;
            $this->customerReference = $customer['reference'] ?? null;

            return $this;
        }

        $this->customerName = $customer->name ?? null;
        $this->customerEmail = $customer->email ?? null;
        $this->customerPhone = $customer->phone ?? null;
        $this->customerReference = (string) ($customer->id ?? '');

        return $this;
    }

    /**
     * Required by Tabby/Tamara for BNPL scoring, ignored by gateways that don't need it.
     * @param array<int, array{name:string, quantity:int, unit_amount:float, category?:string}> $items
     */
    public function items(array $items): static
    {
        $this->items = $items;

        return $this;
    }

    public function callback(string $successUrl, ?string $cancelUrl = null, ?string $failureUrl = null): static
    {
        $this->successUrl = $successUrl;
        $this->cancelUrl = $cancelUrl ?? $successUrl;
        $this->failureUrl = $failureUrl ?? $cancelUrl ?? $successUrl;

        return $this;
    }

    public function orderReference(string $reference): static
    {
        $this->orderReference = $reference;

        return $this;
    }

    public function meta(array $meta): static
    {
        $this->meta = $meta;

        return $this;
    }

    public function createCheckout(): CheckoutResponseDTO
    {
        return $this->gateway->createCheckout($this->toDTO());
    }

    public function toDTO(): PaymentRequestDTO
    {
        return new PaymentRequestDTO(
            amount: $this->amount,
            currency: $this->currency,
            customerName: $this->customerName,
            customerEmail: $this->customerEmail,
            customerPhone: $this->customerPhone,
            customerReference: $this->customerReference,
            items: $this->items,
            successUrl: $this->successUrl,
            cancelUrl: $this->cancelUrl,
            failureUrl: $this->failureUrl,
            orderReference: $this->orderReference,
            meta: $this->meta,
        );
    }

    /**
     * Escape hatch to the underlying driver for gateway-specific methods
     * not covered by the unified contract.
     */
    public function raw(): PaymentGatewayContract
    {
        return $this->gateway;
    }
}
