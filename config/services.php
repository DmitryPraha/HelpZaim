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

    'java_refund' => [
        'base_url' => env('JAVA_REFUND_BASE_URL', 'http://127.0.0.1:8080/api/v1'),
        'timeout' => (int) env('JAVA_REFUND_TIMEOUT', 30),
        'health_timeout' => (int) env('JAVA_REFUND_HEALTH_TIMEOUT', 3),
        'token' => env('JAVA_REFUND_TOKEN'),
    ],

    'internal_services' => [
        'base_url' => env('INTERNAL_SERVICES_BASE_URL', 'http://internal-services:8082/api/internal/services'),
        'timeout' => (int) env('INTERNAL_SERVICES_TIMEOUT', 30),
        'token' => env('INTERNAL_SERVICES_TOKEN'),
    ],

];
