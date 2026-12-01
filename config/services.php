<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'channex' => [
        'url' => env('CHANNEX_URL', 'https://staging.channex.io'),
        'key' => env('CHANNEX_API_KEY'),
    ],

    // Which gateway the website uses: cashfree (default) or razorpay
    'payments' => ['gateway' => env('PAYMENT_GATEWAY', 'cashfree')],

    'cashfree' => [
        'env' => env('CASHFREE_ENV', 'sandbox'), // sandbox or production
        'app_id' => env('CASHFREE_APP_ID'),
        'secret_key' => env('CASHFREE_SECRET_KEY'),
    ],

    // WhatsApp through Wati: API endpoint and token from Wati → API Docs
    'wati' => [
        'url' => env('WATI_API_URL'),
        'token' => env('WATI_TOKEN'),
        'owner_phone' => env('WATI_OWNER_PHONE'),
    ],

    // SMS (India needs DLT-registered sender and templates)
    'sms' => [
        'provider' => env('SMS_PROVIDER'),
        'api_key' => env('SMS_API_KEY'),
        'sender' => env('SMS_SENDER'),
        'dlt_entity_id' => env('SMS_DLT_ENTITY_ID'),
    ],

    'razorpay' => [
        'key_id' => env('RAZORPAY_KEY_ID'),
        'key_secret' => env('RAZORPAY_KEY_SECRET'),
        'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
    ],

];
