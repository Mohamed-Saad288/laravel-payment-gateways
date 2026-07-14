<?php

namespace MohamedSaad\PaymentGateways\Drivers;

use Illuminate\Http\Request;
use MohamedSaad\PaymentGateways\DTOs\CheckoutResponseDTO;
use MohamedSaad\PaymentGateways\DTOs\PaymentRequestDTO;
use MohamedSaad\PaymentGateways\DTOs\PaymentStatus;
use MohamedSaad\PaymentGateways\DTOs\PaymentStatusDTO;
use MohamedSaad\PaymentGateways\DTOs\RefundResponseDTO;
use MohamedSaad\PaymentGateways\DTOs\WebhookResultDTO;
use MohamedSaad\PaymentGateways\Exceptions\PaymentGatewayException;

/**
 * MyFatoorah flow: InitiatePayment -> ExecutePayment -> redirect -> GetPaymentStatus.
 * Docs: https://docs.myfatoorah.com/docs/invoice-api
 */
class MyFatoorahDriver extends AbstractDriver
{
    public function name(): string
    {
        return 'myfatoorah';
    }

    protected function baseUrl(): string
    {
        $isTest = $this->config('test_mode', true);

        return $isTest
            ? "https://apitest.myfatoorah.com"
            : "https://api.myfatoorah.com";
    }

    protected function headers(): array
    {
        return [
            'Authorization' => 'Bearer ' . $this->requireConfig('api_key'),
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];
    }

    public function createCheckout(PaymentRequestDTO $request): CheckoutResponseDTO
    {
        $payload = $this->withoutNulls(array_replace_recursive(
            $this->sendPaymentPayload($request),
            $request->meta['myfatoorah'] ?? $request->meta['payload'] ?? [],
        ));

        $this->validateSendPaymentPayload($payload);

        $response = $this->http->post('v2/SendPayment', [
            'headers' => $this->headers(),
            'json' => $payload,
        ]);

        $data = json_decode($response->getBody()->getContents(), true);
        $invoiceUrl = $data['Data']['InvoiceURL'] ?? null;
        $invoiceId = $data['Data']['InvoiceId'] ?? null;

        return new CheckoutResponseDTO(
            gateway: $this->name(),
            checkoutId: (string) $invoiceId,
            url: $invoiceUrl,
            raw: $data,
        );
    }

    public function verifyPayment(string $reference): PaymentStatusDTO
    {
        $response = $this->http->post('v2/GetPaymentStatus', [
            'headers' => $this->headers(),
            'json' => ['Key' => $reference, 'KeyType' => 'InvoiceId'],
        ]);

        $data = json_decode($response->getBody()->getContents(), true);
        $invoiceStatus = $data['Data']['InvoiceStatus'] ?? 'Pending';

        $status = match ($invoiceStatus) {
            'Paid' => PaymentStatus::Paid,
            'Expired' => PaymentStatus::Expired,
            'Canceled' => PaymentStatus::Cancelled,
            default => PaymentStatus::Pending,
        };

        return new PaymentStatusDTO(
            gateway: $this->name(),
            transactionId: (string) ($data['Data']['InvoiceId'] ?? $reference),
            status: $status,
            amount: $data['Data']['InvoiceValue'] ?? 0,
            currency: $data['Data']['InvoiceDisplayValue'] ?? '',
            raw: $data,
        );
    }

    public function refund(string $transactionId, ?float $amount = null): RefundResponseDTO
    {
        $response = $this->http->post('v2/MakeRefund', [
            'headers' => $this->headers(),
            'json' => [
                'Key' => $transactionId,
                'KeyType' => 'PaymentId',
                'Amount' => $amount,
            ],
        ]);

        $data = json_decode($response->getBody()->getContents(), true);

        return new RefundResponseDTO(
            gateway: $this->name(),
            refundId: (string) ($data['Data']['RefundId'] ?? ''),
            amount: $amount ?? 0,
            successful: $data['IsSuccess'] ?? false,
            raw: $data,
        );
    }

    public function handleWebhook(Request $request): WebhookResultDTO
    {
        // MyFatoorah callback sends paymentId as a query param; the merchant
        // is expected to call GetPaymentStatus to confirm — there's no HMAC signature.
        $paymentId = $request->query('paymentId', $request->input('paymentId'));

        $status = $this->verifyPayment($paymentId);

        return new WebhookResultDTO(
            gateway: $this->name(),
            transactionId: $status->transactionId,
            status: $status->status,
            signatureValid: true, // no signature scheme; trust comes from server-to-server verify call above
            raw: $status->raw,
        );
    }

    protected function sendPaymentPayload(PaymentRequestDTO $request): array
    {
        return [
            'CustomerName' => $request->customerName,
            'NotificationOption' => $request->meta['notification_option'] ?? $this->config('notification_option', 'LNK'),
            'CustomerEmail' => $request->customerEmail,
            'CustomerMobile' => $request->customerPhone,
            'InvoiceValue' => $request->amount,
            'DisplayCurrencyIso' => $request->currency,
            'CallBackUrl' => $request->successUrl,
            'ErrorUrl' => $request->failureUrl,
            'Language' => $request->meta['language'] ?? 'en',
            'CustomerReference' => $request->orderReference,
            'UserDefinedField' => $request->meta['user_defined_field'] ?? null,
            'WebhookUrl' => $request->meta['webhook_url'] ?? null,
            'InvoiceItems' => array_map(fn ($item) => $this->invoiceItem($item), $request->items),
        ];
    }

    protected function invoiceItem(array $item): array
    {
        return $this->withoutNulls([
            'ItemName' => $item['name'] ?? $item['title'] ?? 'Item',
            'Quantity' => (int) ($item['quantity'] ?? 1),
            'UnitPrice' => (float) ($item['unit_amount'] ?? $item['unit_price'] ?? $item['amount'] ?? 0),
        ]);
    }

    protected function validateSendPaymentPayload(array $payload): void
    {
        foreach (['CustomerName', 'NotificationOption', 'InvoiceValue'] as $key) {
            if (!$this->hasValue($payload, $key)) {
                throw PaymentGatewayException::invalidRequest($this->name(), "missing [{$key}] for MyFatoorah SendPayment");
            }
        }
    }

    protected function withoutNulls(array $payload): array
    {
        foreach ($payload as $key => $value) {
            if (is_array($value)) {
                $payload[$key] = $this->withoutNulls($value);
                continue;
            }

            if ($value === null || $value === []) {
                unset($payload[$key]);
            }
        }

        return $payload;
    }

    protected function hasValue(array $payload, string $key): bool
    {
        return array_key_exists($key, $payload)
            && $payload[$key] !== null
            && $payload[$key] !== ''
            && $payload[$key] !== [];
    }
}
