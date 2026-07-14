# Tabby Gateway

Tabby checkout endpoint:

```text
POST https://api.tabby.ai/api/v2/checkout
```

KSA production uses:

```env
TABBY_BASE_URL=https://api.tabby.sa
```

UAE and Kuwait production use:

```env
TABBY_BASE_URL=https://api.tabby.ai
```

Required keys:

```env
TABBY_SECRET_KEY=sk_test_or_live_key
TABBY_PUBLIC_KEY=pk_test_or_live_key
TABBY_MERCHANT_CODE=merchant-code
```

## Create Session

Use the gateway facade:

```php
use MohamedSaad\PaymentGateways\Facades\Tabby;

$checkout = Tabby::amount(100)
    ->currency('AED')
    ->customer([
        'name' => 'John Doe',
        'email' => 'jsmith@example.com',
        'phone' => '500000001',
    ])
    ->items([
        [
            'title' => 'Name of the product',
            'quantity' => 1,
            'unit_price' => '0.00',
            'category' => 'Clothes',
            'reference_id' => 'SKU123',
            'description' => 'Description of the product',
            'discount_amount' => '0.00',
            'image_url' => 'https://example.com/',
            'product_url' => 'https://example.com/',
            'gender' => 'Kids',
            'color' => 'white',
            'product_material' => 'cotton',
            'size_type' => 'EU',
            'size' => 'M',
            'brand' => 'Name of the Brand',
            'is_refundable' => true,
            'barcode' => '12345678',
            'ppn' => 'MNXT2ZM/A',
            'seller' => 'Name of the Seller',
        ],
    ])
    ->callback('https://your-store/success', 'https://your-store/cancel', 'https://your-store/failure')
    ->orderReference('1001')
    ->meta([
        'lang' => 'en',
        'buyer_dob' => '2000-01-20',
        'description' => 'test payload',
        'shipping_address' => [
            'city' => 'Dubai',
            'address' => 'Dubai',
            'zip' => '1111',
        ],
        'order_updated_at' => '2023-11-07T05:31:56Z',
        'tax_amount' => '0.00',
        'shipping_amount' => '0.00',
        'discount_amount' => '0.00',
        'buyer_history' => [
            'registered_since' => '2023-11-07T05:31:56Z',
            'loyalty_level' => 0,
            'wishlist_count' => 0,
            'is_social_networks_connected' => true,
            'is_phone_number_verified' => true,
            'is_email_verified' => true,
        ],
        'order_history' => [
            [
                'purchased_at' => '2023-11-07T05:31:56Z',
                'amount' => '100',
                'status' => 'complete',
                'payment_method' => 'card',
                'buyer' => [
                    'name' => 'John Doe',
                    'email' => 'jsmith@example.com',
                    'phone' => '500000001',
                    'dob' => '2000-01-20',
                ],
                'shipping_address' => [
                    'city' => 'Dubai',
                    'address' => 'Dubai',
                    'zip' => '1111',
                ],
                'items' => [],
            ],
        ],
        'payment_meta' => [
            'customer' => '#customer-id',
            'order_id' => '#1234',
        ],
    ])
    ->createCheckout();

return redirect($checkout->url);
```

The response DTO contains:

```php
$checkout->gateway;       // tabby
$checkout->checkoutId;    // session id
$checkout->referenceCode; // payment id, save it for verify/capture/refund
$checkout->url;           // installments web_url
$checkout->raw;           // full Tabby response
```

## Register Webhook

Tabby webhook endpoint:

```text
POST https://api.tabby.ai/api/v1/webhooks
```

Register the package webhook route with the same secret key environment and merchant code that will receive the payments:

```php
use MohamedSaad\PaymentGateways\Facades\Tabby;

Tabby::registerWebhook(
    'https://www.enteryoursitehere.com/payment-webhooks/tabby',
    [
        'title' => 'X-Webhook-Token',
        'value' => 'Random string to sign the request',
    ]
);
```

Tabby registers webhooks per `merchant_code` and per environment. A production key registers production webhooks, and a test key registers test webhooks. Each merchant code and key pair can have up to 4 webhooks.

## Verify, Capture, Refund

Use the `payment.id` from the checkout response:

```php
$status = Tabby::verifyPayment($paymentId);
$captured = Tabby::capture($paymentId, 100);
$refund = Tabby::refund($paymentId, 50);
```
