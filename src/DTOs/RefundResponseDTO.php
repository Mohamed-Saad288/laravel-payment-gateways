<?php

namespace MohamedSaad\PaymentGateways\DTOs;

class RefundResponseDTO
{
    public function __construct(
        public readonly string $gateway,
        public readonly string $refundId,
        public readonly float $amount,
        public readonly bool $successful,
        public readonly array $raw = [],
    ) {
    }
}
