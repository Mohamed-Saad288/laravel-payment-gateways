<?php

namespace MohamedSaad\PaymentGateways\Events;

use MohamedSaad\PaymentGateways\DTOs\WebhookResultDTO;

class PaymentStatusChanged
{
    public function __construct(
        public readonly WebhookResultDTO $result,
    ) {
    }

    public function getGateway(): string
    {
        return $this->result->gateway;
    }
}
