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
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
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

    /*
    |--------------------------------------------------------------------------
    | Gateway Service Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for the Gateway service that routes requests between
    | microservices in the Discord-like application.
    |
    */

    'gateway' => [
        'client_token' => env('GATEWAY_CLIENT_TOKEN', 'your-secure-gateway-token'),
        'services' => [
            'auth' => env('AUTH_SERVICE_URL', 'http://auth-service:8000'),
            'message' => env('MESSAGE_SERVICE_URL', 'http://message-service:8001'),
            'channel' => env('CHANNEL_SERVICE_URL', 'http://channel-service:8002'),
            'server' => env('SERVER_SERVICE_URL', 'http://server-service:8003'),
        ],
        'timeout' => env('GATEWAY_TIMEOUT', 30),
        'cache_ttl' => env('GATEWAY_CACHE_TTL', 300),
    ],

];
