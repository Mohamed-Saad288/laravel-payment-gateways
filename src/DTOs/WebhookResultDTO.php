<?php

namespace MohamedSaad\PaymentGateways\DTOs;

class WebhookResultDTO
{
    public function __construct(
        public readonly string $gateway,
        public readonly string $transactionId,
        public readonly PaymentStatus $status,
        public readonly bool $signatureValid,
        public readonly array $raw = [],
    ) {
    }
}
