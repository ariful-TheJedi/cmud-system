<?php

$bkashCaBundle = env('BKASH_CA_BUNDLE');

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

    // bKash merchant credentials and API host; configure values in the local environment.
    'bkash' => [
        'env' => env('APP_ENV') === 'production'
            ? 'production'
            : 'sandbox',

        'base_url' => env('APP_ENV') === 'production'
            ? env('BKASH_PRODUCTION_BASE_URL')
            : env('BKASH_SANDBOX_BASE_URL'),

        'username' => env('APP_ENV') === 'production'
            ? env('BKASH_PRODUCTION_USERNAME')
            : env('BKASH_SANDBOX_USERNAME'),

        'password' => env('APP_ENV') === 'production'
            ? env('BKASH_PRODUCTION_PASSWORD')
            : env('BKASH_SANDBOX_PASSWORD'),

        'app_key' => env('APP_ENV') === 'production'
            ? env('BKASH_PRODUCTION_APP_KEY')
            : env('BKASH_SANDBOX_APP_KEY'),

        'app_secret' => env('APP_ENV') === 'production'
            ? env('BKASH_PRODUCTION_APP_SECRET')
            : env('BKASH_SANDBOX_APP_SECRET'),

        'ca_bundle' => is_string($bkashCaBundle) && $bkashCaBundle !== ''
            ? base_path($bkashCaBundle)
            : true,

        'timeout' => (int) env('BKASH_TIMEOUT', 30),
        'merchant_account' => env('BKASH_MERCHANT_ACCOUNT'),
    ],

];
