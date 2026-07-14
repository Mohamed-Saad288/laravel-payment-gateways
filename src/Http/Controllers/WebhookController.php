<?php

namespace MohamedSaad\PaymentGateways\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use MohamedSaad\PaymentGateways\Events\PaymentStatusChanged;
use MohamedSaad\PaymentGateways\Facades\Payment;

class WebhookController
{
    public function handle(Request $request, string $gateway): Response
    {
        $driver = Payment::driver($gateway);

        $result = $driver->handleWebhook($request);

        if (!$result->signatureValid) {
            report(new \RuntimeException("Invalid webhook signature for gateway [{$gateway}]"));

            return response('Invalid signature', 401);
        }

        event(new PaymentStatusChanged($result));

        return response('OK', 200);
    }
}
