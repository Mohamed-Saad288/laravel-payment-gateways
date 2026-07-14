<?php

namespace MohamedSaad\PaymentGateways\DTOs;

enum PaymentStatus: string
{
    case Pending = 'pending';
    case Authorized = 'authorized';
    case Captured = 'captured';
    case Paid = 'paid';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';
    case Expired = 'expired';
}

class PaymentStatusDTO
{
    public function __construct(
        public readonly string $gateway,
        public readonly string $transactionId,
        public readonly PaymentStatus $status,
        public readonly float $amount,
        public readonly string $currency,
        public readonly array $raw = [],
    ) {
    }
}
