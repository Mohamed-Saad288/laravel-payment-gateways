<?php

namespace MohamedSaad\PaymentGateways\DTOs;

class PaymentRequestDTO
{
    /**
     * @param array<int, array{name:string, quantity:int, unit_amount:float, category?:string}> $items
     * @param array<string, mixed> $meta
     */
    public function __construct(
        public readonly float $amount,
        public readonly string $currency,
        public readonly ?string $customerName = null,
        public readonly ?string $customerEmail = null,
        public readonly ?string $customerPhone = null,
        public readonly ?string $customerReference = null,
        public readonly array $items = [],
        public readonly ?string $successUrl = null,
        public readonly ?string $cancelUrl = null,
        public readonly ?string $failureUrl = null,
        public readonly ?string $orderReference = null,
        public readonly array $meta = [],
    ) {
    }

    public function toArray(): array
    {
        return [
            'amount' => $this->amount,
            'currency' => $this->currency,
            'customer_name' => $this->customerName,
            'customer_email' => $this->customerEmail,
            'customer_phone' => $this->customerPhone,
            'customer_reference' => $this->customerReference,
            'items' => $this->items,
            'success_url' => $this->successUrl,
            'cancel_url' => $this->cancelUrl,
            'failure_url' => $this->failureUrl,
            'order_reference' => $this->orderReference,
            'meta' => $this->meta,
        ];
    }
}
