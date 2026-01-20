<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'forjawaly' => [
        'key' => env('FORJAWALY_API_KEY'),
        'secret' => env('FORJAWALY_API_SECRET'),
        'sender' => env('FORJAWALY_SENDER'),
        'base_url' => env('FORJAWALY_URL', 'https://api-sms.4jawaly.com/api/v1/'),
    ],

    // SMS Service Providers
    'unifonic' => [
        'app_sid' => env('UNIFONIC_APP_SID'),
        'sender_id' => env('UNIFONIC_SENDER_ID', 'Abeer'),
    ],

    'mobily' => [
        'username' => env('MOBILY_USERNAME'),
        'password' => env('MOBILY_PASSWORD'),
        'sender' => env('MOBILY_SENDER', 'Abeer'),
    ],

    'fourjawaly' => [
        'username' => env('4JAWALY_USERNAME'),
        'password' => env('4JAWALY_PASSWORD'),
        'sender' => env('4JAWALY_SENDER', 'Abeer'),
    ],
    
    'paymob' => [
        'base_url' => env('PAYMOB_BASE_URL', 'https://accept.paymob.com/api'),
        'api_key' => env('PAYMOB_API_KEY'),
        'merchant_id' => env('PAYMOB_MERCHANT_ID'),
        'integration_id' => env('PAYMOB_INTEGRATION_ID'),
        'iframe_id' => env('PAYMOB_IFRAME_ID'),
        'hmac_key' => env('PAYMOB_HMAC_SECRET'),
    ],
];
