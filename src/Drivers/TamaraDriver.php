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
 * Tamara (BNPL) flow: Create Checkout Session -> redirect -> Authorise -> Capture.
 * Docs: https://docs.tamara.co/
 */
class TamaraDriver extends AbstractDriver
{
    public function name(): string
    {
        return 'tamara';
    }

    protected function baseUrl(): string
    {
        return $this->config('base_url', 'https://api-sandbox.tamara.co');
    }

    protected function headers(): array
    {
        return [
            'Authorization' => 'Bearer ' . $this->requireConfig('api_token'),
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];
    }

    public function createCheckout(PaymentRequestDTO $request): CheckoutResponseDTO
    {
        $payload = $this->withoutNulls(array_replace_recursive(
            $this->checkoutPayload($request),
            $request->meta['tamara'] ?? $request->meta['payload'] ?? [],
        ));

        $this->validateCheckoutPayload($payload);

        $response = $this->http->post('checkout', [
            'headers' => $this->headers(),
            'json' => $payload,
        ]);

        $data = json_decode($response->getBody()->getContents(), true) ?: [];

        return new CheckoutResponseDTO(
            gateway: $this->name(),
            checkoutId: (string) ($data['checkout_id'] ?? $data['order_id'] ?? ''),
            url: $data['checkout_url'] ?? null,
            referenceCode: $data['order_id'] ?? null,
            raw: $data,
        );
    }

    public function registerWebhook(array $payload): array
    {
        $response = $this->http->post('webhooks', [
            'headers' => $this->headers(),
            'json' => $payload,
        ]);

        return json_decode($response->getBody()->getContents(), true) ?: [];
    }

    public function createWebhook(array $payload): array
    {
        return $this->registerWebhook($payload);
    }

    public function verifyPayment(string $reference): PaymentStatusDTO
    {
        $response = $this->http->get("orders/{$reference}", [
            'headers' => $this->headers(),
        ]);

        $data = json_decode($response->getBody()->getContents(), true);
        $status = match ($data['status'] ?? 'new') {
            'approved' => PaymentStatus::Authorized,
            'fully_captured' => PaymentStatus::Captured,
            'declined', 'canceled', 'expired' => PaymentStatus::Failed,
            'fully_refunded' => PaymentStatus::Refunded,
            default => PaymentStatus::Pending,
        };

        return new PaymentStatusDTO(
            gateway: $this->name(),
            transactionId: (string) ($data['order_id'] ?? $reference),
            status: $status,
            amount: (float) ($data['total_amount']['amount'] ?? 0),
            currency: $data['total_amount']['currency'] ?? '',
            raw: $data,
        );
    }

    /**
     * Tamara requires an explicit authorise step, then capture, before settlement.
     */
    public function authorise(string $orderId): PaymentStatusDTO
    {
        $response = $this->http->post("orders/{$orderId}/authorise", [
            'headers' => $this->headers(),
        ]);

        $data = json_decode($response->getBody()->getContents(), true);

        return new PaymentStatusDTO(
            gateway: $this->name(),
            transactionId: $orderId,
            status: PaymentStatus::Authorized,
            amount: (float) ($data['total_amount']['amount'] ?? 0),
            currency: $data['total_amount']['currency'] ?? '',
            raw: $data,
        );
    }

    public function refund(string $transactionId, ?float $amount = null): RefundResponseDTO
    {
        $response = $this->http->post('payments/simplified-refund', [
            'headers' => $this->headers(),
            'json' => array_filter([
                'order_id' => $transactionId,
                'total_amount' => $amount ? [
                    'amount' => number_format($amount, 2, '.', ''),
                    'currency' => $this->config('currency', 'SAR'),
                ] : null,
            ]),
        ]);

        $data = json_decode($response->getBody()->getContents(), true);

        return new RefundResponseDTO(
            gateway: $this->name(),
            refundId: (string) ($data['refund_id'] ?? ''),
            amount: $amount ?? 0,
            successful: isset($data['refund_id']),
            raw: $data,
        );
    }

    public function handleWebhook(Request $request): WebhookResultDTO
    {
        $payload = $request->all();
        $signature = $request->header('Tamara-Signature');

        $valid = $this->verifySignature($payload, $signature);

        $status = match ($payload['order_status'] ?? '') {
            'approved' => PaymentStatus::Authorized,
            'fully_captured' => PaymentStatus::Captured,
            'declined', 'canceled', 'expired' => PaymentStatus::Failed,
            default => PaymentStatus::Pending,
        };

        return new WebhookResultDTO(
            gateway: $this->name(),
            transactionId: (string) ($payload['order_id'] ?? ''),
            status: $status,
            signatureValid: $valid,
            raw: $payload,
        );
    }

    protected function verifySignature(array $payload, ?string $signature): bool
    {
        if (!$signature) {
            return false;
        }

        $calculated = hash_hmac(
            'sha256',
            json_encode($payload, JSON_UNESCAPED_SLASHES),
            $this->config('notification_token', '')
        );

        return hash_equals($calculated, $signature);
    }

    protected function checkoutPayload(PaymentRequestDTO $request): array
    {
        [$firstName, $lastName] = $this->splitName($request->customerName);

        return [
            'total_amount' => $this->money($request->amount, $request->currency),
            'shipping_amount' => $request->meta['shipping_amount'] ?? null,
            'tax_amount' => $request->meta['tax_amount'] ?? null,
            'order_reference_id' => $request->orderReference,
            'order_number' => $request->meta['order_number'] ?? $request->orderReference,
            'discount' => $request->meta['discount'] ?? null,
            'items' => array_map(fn ($item) => $this->checkoutItem($item, $request->currency), $request->items),
            'consumer' => [
                'email' => $request->customerEmail,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'phone_number' => $request->customerPhone,
            ],
            'country_code' => $request->meta['country_code'] ?? 'SA',
            'description' => $request->meta['description'] ?? null,
            'merchant_url' => [
                'cancel' => $request->cancelUrl,
                'failure' => $request->failureUrl,
                'success' => $request->successUrl,
                'notification' => $request->meta['notification_url'] ?? null,
            ],
            'billing_address' => $request->meta['billing_address'] ?? null,
            'shipping_address' => $request->meta['shipping_address'] ?? null,
            'platform' => $request->meta['platform'] ?? null,
            'is_mobile' => $request->meta['is_mobile'] ?? null,
            'locale' => $request->meta['locale'] ?? null,
            'risk_assessment' => $request->meta['risk_assessment'] ?? null,
            'additional_data' => $request->meta['additional_data'] ?? null,
        ];
    }

    protected function checkoutItem(array $item, string $currency): array
    {
        if (isset($item['unit_price'], $item['total_amount'])) {
            return $item;
        }

        $quantity = (int) ($item['quantity'] ?? 1);
        $unitAmount = (float) ($item['unit_amount'] ?? $item['amount'] ?? 0);

        return $this->withoutNulls([
            'name' => $item['name'] ?? $item['title'] ?? '',
            'type' => $item['type'] ?? $item['category'] ?? 'General',
            'reference_id' => $item['reference_id'] ?? $item['sku'] ?? null,
            'sku' => $item['sku'] ?? null,
            'quantity' => $quantity,
            'discount_amount' => $item['discount_amount'] ?? null,
            'tax_amount' => $item['tax_amount'] ?? null,
            'unit_price' => $this->money($unitAmount, $currency),
            'total_amount' => $this->money($unitAmount * $quantity, $currency),
            'item_url' => $item['item_url'] ?? $item['product_url'] ?? null,
            'image_url' => $item['image_url'] ?? null,
        ]);
    }

    protected function money(float|int|string $amount, string $currency): array
    {
        return [
            'amount' => round((float) $amount, 2),
            'currency' => $currency,
        ];
    }

    protected function splitName(?string $name): array
    {
        $parts = preg_split('/\s+/', trim((string) $name), 2);

        return [$parts[0] ?? null, $parts[1] ?? ''];
    }

    protected function withoutNulls(array $payload): array
    {
        foreach ($payload as $key => $value) {
            if (is_array($value)) {
                $payload[$key] = $this->withoutNulls($value);
                continue;
            }

            if ($value === null) {
                unset($payload[$key]);
            }
        }

        return $payload;
    }

    protected function validateCheckoutPayload(array $payload): void
    {
        $required = [
            'total_amount.amount',
            'total_amount.currency',
            'order_reference_id',
            'order_number',
            'items',
            'consumer.email',
            'consumer.first_name',
            'consumer.phone_number',
            'country_code',
            'merchant_url.cancel',
            'merchant_url.failure',
            'merchant_url.success',
        ];

        foreach ($required as $path) {
            if (!$this->hasValue($payload, $path)) {
                throw PaymentGatewayException::invalidRequest($this->name(), "missing [{$path}] for Tamara checkout");
            }
        }
    }

    protected function hasValue(array $payload, string $path): bool
    {
        $value = $payload;

        foreach (explode('.', $path) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return false;
            }

            $value = $value[$segment];
        }

        return $value !== null && $value !== '';
    }
}
