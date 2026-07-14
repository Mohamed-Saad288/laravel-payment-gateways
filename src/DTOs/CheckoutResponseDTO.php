<?php

namespace MohamedSaad\PaymentGateways\DTOs;

class CheckoutResponseDTO
{
    public function __construct(
        public readonly string $gateway,
        public readonly string $checkoutId,
        public readonly ?string $url,
        public readonly ?string $referenceCode = null, // e.g. Fawry-style reference codes
        public readonly array $raw = [],
    ) {
    }
}
