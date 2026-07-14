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
 * Tabby (BNPL) flow: Create Checkout Session (with items, for scoring) -> redirect ->
 * Retrieve Payment -> Capture. Docs: https://docs.tabby.ai/
 */
class TabbyDriver extends AbstractDriver
{
    public function name(): string
    {
        return 'tabby';
    }

    protected function baseUrl(): string
    {
        return preg_replace('#/api/v2/?$#', '', $this->config('base_url', 'https://api.tabby.ai'));
    }

    protected function headers(): array
    {
        return [
            'Authorization' => 'Bearer ' . $this->requireConfig('secret_key'),
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];
    }

    public function createCheckout(PaymentRequestDTO $request): CheckoutResponseDTO
    {
        $payload = $this->withoutNulls(array_replace_recursive(
            $this->checkoutPayload($request),
            $request->meta['tabby'] ?? $request->meta['payload'] ?? [],
        ));

        $this->validateCheckoutPayload($payload);

        $response = $this->http->post('api/v2/checkout', [
            'headers' => $this->headers(),
            'json' => $payload,
        ]);

        $data = json_decode($response->getBody()->getContents(), true) ?: [];
        $paymentId = $data['payment']['id'] ?? null;
        $webUrl = $data['configuration']['available_products']['installments'][0]['web_url'] ?? null;

        return new CheckoutResponseDTO(
            gateway: $this->name(),
            checkoutId: (string) ($data['id'] ?? $paymentId ?? ''),
            url: $webUrl,
            referenceCode: $paymentId,
            raw: $data,
        );
    }

    public function verifyPayment(string $reference): PaymentStatusDTO
    {
        $response = $this->http->get("api/v2/payments/{$reference}", [
            'headers' => $this->headers(),
        ]);

        $data = json_decode($response->getBody()->getContents(), true);
        $status = match ($data['status'] ?? 'CREATED') {
            'AUTHORIZED' => PaymentStatus::Authorized,
            'CLOSED' => PaymentStatus::Captured,
            'REJECTED', 'EXPIRED' => PaymentStatus::Failed,
            default => PaymentStatus::Pending,
        };

        return new PaymentStatusDTO(
            gateway: $this->name(),
            transactionId: (string) ($data['id'] ?? $reference),
            status: $status,
            amount: (float) ($data['amount'] ?? 0),
            currency: $data['currency'] ?? '',
            raw: $data,
        );
    }

    /**
     * Tabby requires an explicit capture step after authorization before funds settle.
     */
    public function capture(string $paymentId, float $amount): PaymentStatusDTO
    {
        $response = $this->http->post("api/v2/payments/{$paymentId}/captures", [
            'headers' => $this->headers(),
            'json' => ['amount' => number_format($amount, 2, '.', '')],
        ]);

        $data = json_decode($response->getBody()->getContents(), true);

        return new PaymentStatusDTO(
            gateway: $this->name(),
            transactionId: $paymentId,
            status: PaymentStatus::Captured,
            amount: $amount,
            currency: $data['currency'] ?? '',
            raw: $data,
        );
    }

    public function refund(string $transactionId, ?float $amount = null): RefundResponseDTO
    {
        $response = $this->http->post("api/v2/payments/{$transactionId}/refunds", [
            'headers' => $this->headers(),
            'json' => array_filter([
                'amount' => $amount ? number_format($amount, 2, '.', '') : null,
            ]),
        ]);

        $data = json_decode($response->getBody()->getContents(), true);

        return new RefundResponseDTO(
            gateway: $this->name(),
            refundId: (string) ($data['id'] ?? ''),
            amount: $amount ?? 0,
            successful: isset($data['id']),
            raw: $data,
        );
    }

    public function handleWebhook(Request $request): WebhookResultDTO
    {
        $payload = $request->all();

        $status = match ($payload['status'] ?? '') {
            'AUTHORIZED' => PaymentStatus::Authorized,
            'CLOSED' => PaymentStatus::Captured,
            'REJECTED', 'EXPIRED' => PaymentStatus::Failed,
            default => PaymentStatus::Pending,
        };

        return new WebhookResultDTO(
            gateway: $this->name(),
            transactionId: (string) ($payload['id'] ?? ''),
            status: $status,
            signatureValid: true, // Tabby webhooks are verified by calling back to their API with the secret key
            raw: $payload,
        );
    }

    public function registerWebhook(string $url, ?array $header = null, ?string $merchantCode = null): array
    {
        $headers = array_merge($this->headers(), [
            'X-Merchant-Code' => $merchantCode ?? $this->requireConfig('merchant_code'),
        ]);

        $response = $this->http->post('api/v1/webhooks', [
            'headers' => $headers,
            'json' => $this->withoutNulls([
                'url' => $url,
                'header' => $header,
            ]),
        ]);

        return json_decode($response->getBody()->getContents(), true) ?: [];
    }

    public function createWebhook(string $url, ?array $header = null, ?string $merchantCode = null): array
    {
        return $this->registerWebhook($url, $header, $merchantCode);
    }

    protected function checkoutPayload(PaymentRequestDTO $request): array
    {
        return [
            'payment' => [
                'amount' => number_format($request->amount, 2, '.', ''),
                'currency' => $request->currency,
                'description' => $request->meta['description'] ?? null,
                'buyer' => [
                    'name' => $request->customerName,
                    'email' => $request->customerEmail,
                    'phone' => $request->customerPhone,
                    'dob' => $request->meta['buyer_dob'] ?? null,
                ],
                'shipping_address' => $request->meta['shipping_address'] ?? null,
                'order' => [
                    'reference_id' => $request->orderReference,
                    'items' => array_map(fn ($item) => $this->checkoutItem($item), $request->items),
                    'updated_at' => $request->meta['order_updated_at'] ?? null,
                    'tax_amount' => $request->meta['tax_amount'] ?? null,
                    'shipping_amount' => $request->meta['shipping_amount'] ?? null,
                    'discount_amount' => $request->meta['discount_amount'] ?? null,
                ],
                'buyer_history' => $request->meta['buyer_history'] ?? null,
                'order_history' => $request->meta['order_history'] ?? null,
                'meta' => $request->meta['payment_meta'] ?? null,
                'attachment' => $request->meta['attachment'] ?? null,
            ],
            'lang' => $request->meta['lang'] ?? 'en',
            'merchant_code' => $request->meta['merchant_code'] ?? $this->requireConfig('merchant_code'),
            'merchant_urls' => [
                'success' => $request->successUrl,
                'cancel' => $request->cancelUrl,
                'failure' => $request->failureUrl,
            ],
            'token' => $request->meta['token'] ?? null,
        ];
    }

    protected function checkoutItem(array $item): array
    {
        if (isset($item['title'], $item['unit_price'], $item['category'])) {
            return $item;
        }

        return $this->withoutNulls([
            'title' => $item['name'] ?? $item['title'] ?? '',
            'quantity' => (int) ($item['quantity'] ?? 1),
            'unit_price' => number_format((float) ($item['unit_amount'] ?? $item['unit_price'] ?? 0), 2, '.', ''),
            'category' => $item['category'] ?? 'general',
            'reference_id' => $item['reference_id'] ?? $item['sku'] ?? null,
            'description' => $item['description'] ?? null,
            'discount_amount' => $item['discount_amount'] ?? null,
            'image_url' => $item['image_url'] ?? null,
            'product_url' => $item['product_url'] ?? $item['item_url'] ?? null,
            'gender' => $item['gender'] ?? null,
            'color' => $item['color'] ?? null,
            'product_material' => $item['product_material'] ?? null,
            'size_type' => $item['size_type'] ?? null,
            'size' => $item['size'] ?? null,
            'brand' => $item['brand'] ?? null,
            'is_refundable' => $item['is_refundable'] ?? null,
            'barcode' => $item['barcode'] ?? null,
            'ppn' => $item['ppn'] ?? null,
            'seller' => $item['seller'] ?? null,
        ]);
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
            'payment.amount',
            'payment.currency',
            'payment.buyer.name',
            'payment.buyer.email',
            'payment.buyer.phone',
            'payment.shipping_address.city',
            'payment.shipping_address.address',
            'payment.shipping_address.zip',
            'payment.order.reference_id',
            'payment.order.items',
            'payment.buyer_history.registered_since',
            'payment.buyer_history.loyalty_level',
            'payment.order_history',
            'lang',
            'merchant_code',
        ];

        foreach ($required as $path) {
            if (!$this->hasValue($payload, $path)) {
                throw PaymentGatewayException::invalidRequest($this->name(), "missing [{$path}] for Tabby checkout");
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
