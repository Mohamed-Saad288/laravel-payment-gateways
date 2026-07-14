# Tamara Gateway

Tamara checkout endpoint:

```text
POST https://{environment}.tamara.co/checkout
```

For sandbox, set:

```env
TAMARA_BASE_URL=https://api-sandbox.tamara.co
TAMARA_API_TOKEN=your-token
TAMARA_NOTIFICATION_TOKEN=your-webhook-token
```

## Create Checkout

Use the gateway facade:

```php
use MohamedSaad\PaymentGateways\Facades\Tamara;

$checkout = Tamara::amount(300)
    ->currency('SAR')
    ->customer([
        'name' => 'Mona Lisa',
        'email' => 'customer@email.com',
        'phone' => '566027755',
    ])
    ->items([
        [
            'name' => 'Lego City 8601',
            'type' => 'Digital',
            'reference_id' => '123',
            'sku' => 'SA-12436',
            'quantity' => 1,
            'unit_amount' => 490,
            'discount_amount' => ['amount' => 100, 'currency' => 'SAR'],
            'tax_amount' => ['amount' => 10, 'currency' => 'SAR'],
            'item_url' => 'https://item-url.com/1234',
            'image_url' => 'https://image-url.com/1234',
        ],
    ])
    ->callback('http://example.com/#/success', 'http://example.com/#/cancel', 'http://example.com/#/fail')
    ->orderReference('abd12331-a123-1234-4567-fbde34ae')
    ->meta([
        'order_number' => 'A123125',
        'shipping_amount' => ['amount' => 1, 'currency' => 'SAR'],
        'tax_amount' => ['amount' => 1, 'currency' => 'SAR'],
        'discount' => ['amount' => ['amount' => 0, 'currency' => 'SAR']],
        'country_code' => 'SA',
        'description' => 'Enter order description here.',
        'billing_address' => [
            'city' => 'Riyadh',
            'country_code' => 'SA',
            'first_name' => 'Mona',
            'last_name' => 'Lisa',
            'line1' => '3764 Al Urubah Rd',
            'line2' => 'string',
            'phone_number' => '532298658',
            'region' => 'As Sulimaniyah',
        ],
        'shipping_address' => [
            'city' => 'Riyadh',
            'country_code' => 'SA',
            'first_name' => 'Mona',
            'last_name' => 'Lisa',
            'line1' => '3764 Al Urubah Rd',
            'line2' => 'string',
            'phone_number' => '532298658',
            'region' => 'As Sulimaniyah',
        ],
        'platform' => 'platform name here',
        'is_mobile' => false,
        'locale' => 'ar_SA',
        'risk_assessment' => [
            'customer_age' => 21,
            'customer_dob' => '01-12-2000',
            'customer_gender' => 'Female',
            'customer_nationality' => 'SA',
            'is_premium_customer' => false,
            'is_existing_customer' => false,
            'is_guest_user' => false,
            'account_creation_date' => '12-06-2020',
            'platform_account_creation_date' => '12-06-2020',
            'date_of_first_transaction' => '12-06-2020',
            'is_card_on_file' => false,
            'is_COD_customer' => false,
            'has_delivered_order' => true,
            'is_phone_verified' => false,
            'is_fraudulent_customer' => false,
            'total_ltv' => 200,
            'total_order_count' => 15,
            'order_amount_last3months' => 2000,
            'order_count_last3months' => 10,
            'last_order_date' => '12-06-2020',
            'last_order_amount' => 2000,
            'reward_program_enrolled' => false,
            'reward_program_points' => 2000,
        ],
        'additional_data' => [
            'delivery_method' => 'Home Delivery',
            'pickup_store' => 'Store A',
            'store_code' => 'Branch A',
            'vendor_amount' => 0,
            'merchant_settlement_amount' => 0,
            'vendor_reference_code' => 'AZ1234',
        ],
    ])
    ->createCheckout();

return redirect($checkout->url);
```

The response DTO contains:

```php
$checkout->gateway;       // tamara
$checkout->checkoutId;    // checkout_id
$checkout->referenceCode; // order_id
$checkout->url;           // checkout_url
$checkout->raw;           // full Tamara response
```

## Register Webhook

Tamara webhook endpoint:

```text
POST https://{environment}.tamara.co/webhooks
```

Register the package webhook route in the Tamara dashboard, or call the API:

```php
use MohamedSaad\PaymentGateways\Facades\Tamara;

Tamara::registerWebhook([
    'type' => 'order',
    'events' => [
        'order_approved',
        'order_authorised',
        'order_canceled',
        'order_updated',
        'order_captured',
        'order_refunded',
    ],
    'url' => 'https://www.enteryoursitehere.com/payment-webhooks/tamara',
    'headers' => [
        'authorization' => '123344-1231-abcd-adfe-123456',
    ],
]);
```

In production, replace the URL with your real route:

```php
route('payment-gateways.webhook', ['gateway' => 'tamara']);
```

## Verify, Authorise, Refund

```php
$status = Tamara::verifyPayment($orderId);
$authorised = Tamara::authorise($orderId);
$refund = Tamara::refund($orderId, 50);
```
