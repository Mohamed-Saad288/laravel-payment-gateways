<?php

return [

    // Default gateway used when Payment::via() is called with no argument.
    'default' => env('PAYMENT_GATEWAY_DEFAULT', 'paymob'),

    // Path segment for the shared webhook route: POST /{webhook_path}/{gateway}
    'webhook_path' => env('PAYMENT_GATEWAY_WEBHOOK_PATH', 'payment-webhooks'),

    'webhook_middleware' => ['api'],

    'gateways' => [

        'paymob' => [
            'driver' => \MohamedSaad\PaymentGateways\Drivers\PaymobDriver::class,
            'base_url' => env('PAYMOB_BASE_URL', 'https://accept.paymob.com'),
            'secret_key' => env('PAYMOB_SECRET_KEY'),
            'public_key' => env('PAYMOB_PUBLIC_KEY'),
            'payment_methods' => env('PAYMOB_PAYMENT_METHODS'),
            'expiration' => env('PAYMOB_EXPIRATION', 3600),
            'api_key' => env('PAYMOB_API_KEY'),
            'integration_id' => env('PAYMOB_INTEGRATION_ID'),
            'iframe_id' => env('PAYMOB_IFRAME_ID'),
            'hmac_secret' => env('PAYMOB_HMAC_SECRET'),
        ],

        'myfatoorah' => [
            'driver' => \MohamedSaad\PaymentGateways\Drivers\MyFatoorahDriver::class,
            'api_key' => env('MYFATOORAH_API_KEY'),
            'country' => env('MYFATOORAH_COUNTRY', 'SA'),
            'test_mode' => env('MYFATOORAH_TEST_MODE', true),
            'notification_option' => env('MYFATOORAH_NOTIFICATION_OPTION', 'LNK'),
        ],

        'tabby' => [
            'driver' => \MohamedSaad\PaymentGateways\Drivers\TabbyDriver::class,
            'base_url' => env('TABBY_BASE_URL', 'https://api.tabby.ai'),
            'secret_key' => env('TABBY_SECRET_KEY'),
            'public_key' => env('TABBY_PUBLIC_KEY'),
            'merchant_code' => env('TABBY_MERCHANT_CODE'),
        ],

        'tamara' => [
            'driver' => \MohamedSaad\PaymentGateways\Drivers\TamaraDriver::class,
            'base_url' => env('TAMARA_BASE_URL', 'https://api-sandbox.tamara.co'),
            'api_token' => env('TAMARA_API_TOKEN'),
            'notification_token' => env('TAMARA_NOTIFICATION_TOKEN'),
        ],

    ],

];
