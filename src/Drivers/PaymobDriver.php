<?php

namespace MohamedSaad\PaymentGateways\Drivers;

use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\Request;
use MohamedSaad\PaymentGateways\DTOs\CheckoutResponseDTO;
use MohamedSaad\PaymentGateways\DTOs\PaymentRequestDTO;
use MohamedSaad\PaymentGateways\DTOs\PaymentStatus;
use MohamedSaad\PaymentGateways\DTOs\PaymentStatusDTO;
use MohamedSaad\PaymentGateways\DTOs\RefundResponseDTO;
use MohamedSaad\PaymentGateways\DTOs\WebhookResultDTO;
use MohamedSaad\PaymentGateways\Exceptions\PaymentGatewayException;

/**
 * Paymob Unified Checkout flow: create intention -> redirect with client secret.
 */
class PaymobDriver extends AbstractDriver
{
    public function name(): string
    {
        return 'paymob';
    }

    protected function baseUrl(): string
    {
        return $this->config('base_url', 'https://accept.paymob.com');
    }

    protected function headers(): array
    {
        return [
            'Authorization' => 'Token ' . $this->requireConfig('secret_key'),
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];
    }

    protected function authToken(): string
    {
        try {
            $response = $this->http->post('api/auth/tokens', [
                'json' => ['api_key' => $this->requireConfig('api_key')],
            ]);
        } catch (GuzzleException $e) {
            throw PaymentGatewayException::requestFailed($this->name(), $e->getMessage());
        }

        return json_decode($response->getBody()->getContents(), true)['token'];
    }

    public function createCheckout(PaymentRequestDTO $request): CheckoutResponseDTO
    {
        $payload = $this->withoutNulls(array_replace_recursive(
            $this->intentionPayload($request),
            $request->meta['paymob'] ?? $request->meta['payload'] ?? [],
        ));

        $this->validateIntentionPayload($payload);

        $response = $this->http->post('v1/intention/', [
            'headers' => $this->headers(),
            'json' => $payload,
        ]);

        $data = json_decode($response->getBody()->getContents(), true) ?: [];
        $clientSecret = $data['client_secret'] ?? null;

        return new CheckoutResponseDTO(
            gateway: $this->name(),
            checkoutId: (string) ($data['id'] ?? $data['intention_order_id'] ?? ''),
            url: $clientSecret ? $this->unifiedCheckoutUrl($clientSecret) : null,
            referenceCode: isset($data['intention_order_id']) ? (string) $data['intention_order_id'] : null,
            raw: $data,
        );
    }

    public function verifyPayment(string $reference): PaymentStatusDTO
    {
        $token = $this->authToken();

        $response = $this->http->get("api/ecommerce/orders/{$reference}", [
            'query' => ['token' => $token],
        ]);
        $data = json_decode($response->getBody()->getContents(), true);

        $lastTransaction = $data['transactions'][0] ?? [];
        $success = $lastTransaction['success'] ?? false;

        return new PaymentStatusDTO(
            gateway: $this->name(),
            transactionId: (string) ($lastTransaction['id'] ?? $reference),
            status: $success ? PaymentStatus::Paid : PaymentStatus::Failed,
            amount: ($data['amount_cents'] ?? 0) / 100,
            currency: $data['currency'] ?? 'EGP',
            raw: $data,
        );
    }

    public function refund(string $transactionId, ?float $amount = null): RefundResponseDTO
    {
        $token = $this->authToken();

        $response = $this->http->post('api/acceptance/void_refund/refund', [
            'json' => [
                'auth_token' => $token,
                'transaction_id' => $transactionId,
                'amount_cents' => $amount ? (int) round($amount * 100) : null,
            ],
        ]);
        $data = json_decode($response->getBody()->getContents(), true);

        return new RefundResponseDTO(
            gateway: $this->name(),
            refundId: (string) ($data['id'] ?? ''),
            amount: ($data['amount_cents'] ?? 0) / 100,
            successful: $data['success'] ?? false,
            raw: $data,
        );
    }

    public function handleWebhook(Request $request): WebhookResultDTO
    {
        $payload = $request->input('obj', $request->all());
        $hmacReceived = $request->query('hmac');

        $valid = $this->verifyHmac($payload, $hmacReceived);

        $success = $payload['success'] ?? false;

        return new WebhookResultDTO(
            gateway: $this->name(),
            transactionId: (string) ($payload['id'] ?? ''),
            status: $success ? PaymentStatus::Paid : PaymentStatus::Failed,
            signatureValid: $valid,
            raw: $payload,
        );
    }

    protected function verifyHmac(array $payload, ?string $hmacReceived): bool
    {
        if (!$hmacReceived) {
            return false;
        }

        // Paymob concatenates specific ordered fields for HMAC calculation.
        // See: https://docs.paymob.com/docs/transaction-processed-callback
        $orderedKeys = [
            'amount_cents', 'created_at', 'currency', 'error_occured',
            'has_parent_transaction', 'id', 'integration_id', 'is_3d_secure',
            'is_auth', 'is_capture', 'is_refunded', 'is_standalone_payment',
            'is_voided', 'order.id', 'owner', 'pending', 'source_data.pan',
            'source_data.sub_type', 'source_data.type', 'success',
        ];

        $concatenated = '';
        foreach ($orderedKeys as $key) {
            $value = data_get($payload, $key);
            $concatenated .= is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
        }

        $calculated = hash_hmac('sha512', $concatenated, $this->config('hmac_secret', ''));

        return hash_equals($calculated, (string) $hmacReceived);
    }

    protected function intentionPayload(PaymentRequestDTO $request): array
    {
        [$firstName, $lastName] = $this->splitName($request->customerName);

        return [
            'amount' => (int) round($request->amount * 100),
            'currency' => $request->currency,
            'payment_methods' => $request->meta['payment_methods'] ?? $this->paymentMethods(),
            'items' => array_map(fn ($item) => $this->intentionItem($item), $request->items),
            'billing_data' => [
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $request->customerEmail,
                'phone_number' => $request->customerPhone,
                'apartment' => $request->meta['billing_data']['apartment'] ?? 'NA',
                'floor' => $request->meta['billing_data']['floor'] ?? 'NA',
                'street' => $request->meta['billing_data']['street'] ?? 'NA',
                'building' => $request->meta['billing_data']['building'] ?? 'NA',
                'city' => $request->meta['billing_data']['city'] ?? 'NA',
                'country' => $request->meta['billing_data']['country'] ?? $request->meta['country'] ?? 'EG',
                'state' => $request->meta['billing_data']['state'] ?? 'NA',
                'postal_code' => $request->meta['billing_data']['postal_code'] ?? 'NA',
            ],
            'extras' => $request->meta['extras'] ?? null,
            'special_reference' => $request->orderReference,
            'expiration' => (int) $this->config('expiration', 3600),
            'notification_url' => $request->meta['notification_url'] ?? null,
            'redirection_url' => $request->successUrl,
        ];
    }

    protected function paymentMethods(): array
    {
        $methods = $this->requireConfig('payment_methods');

        if (is_array($methods)) {
            return $methods;
        }

        return array_map(
            fn (string $method) => is_numeric($method) ? (int) $method : $method,
            array_filter(array_map('trim', explode(',', (string) $methods))),
        );
    }

    protected function intentionItem(array $item): array
    {
        $quantity = (int) ($item['quantity'] ?? 1);
        $unitAmount = (float) ($item['unit_amount'] ?? $item['amount'] ?? 0);

        return $this->withoutNulls([
            'name' => $item['name'] ?? $item['title'] ?? 'Item',
            'amount' => isset($item['amount_cents']) ? (int) $item['amount_cents'] : (int) round($unitAmount * 100),
            'description' => $item['description'] ?? $item['name'] ?? $item['title'] ?? null,
            'quantity' => $quantity,
        ]);
    }

    protected function unifiedCheckoutUrl(string $clientSecret): string
    {
        $url = rtrim($this->config('checkout_url', rtrim($this->baseUrl(), '/') . '/unifiedcheckout/'), '/');

        return $url . '/?' . http_build_query([
            'publicKey' => $this->requireConfig('public_key'),
            'clientSecret' => $clientSecret,
        ]);
    }

    protected function validateIntentionPayload(array $payload): void
    {
        foreach (['amount', 'currency', 'payment_methods', 'billing_data', 'special_reference'] as $key) {
            if (!$this->hasValue($payload, $key)) {
                throw PaymentGatewayException::invalidRequest($this->name(), "missing [{$key}] for Paymob intention");
            }
        }
    }

    protected function splitName(?string $name): array
    {
        $parts = preg_split('/\s+/', trim((string) $name), 2);

        return [$parts[0] ?: 'NA', $parts[1] ?? 'NA'];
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

    protected function hasValue(array $payload, string $path): bool
    {
        $value = $payload;

        foreach (explode('.', $path) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return false;
            }

            $value = $value[$segment];
        }

        return $value !== null && $value !== '' && $value !== [];
    }
}
