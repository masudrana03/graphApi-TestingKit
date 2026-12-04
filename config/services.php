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

    'meta_graph' => [
        'token_store_path' => env('META_GRAPH_TOKEN_STORE_PATH', 'meta-graph/access-tokens.enc'),
        'refresh_margin_days' => env('META_GRAPH_TOKEN_REFRESH_MARGIN_DAYS', 7),
    ],

    'facebook' => [
        'graph_version' => env('FACEBOOK_GRAPH_VERSION', 'v27.0'),
        'access_token' => env('FACEBOOK_ACCESS_TOKEN'),
        'access_token_type' => env('FACEBOOK_ACCESS_TOKEN_TYPE', 'user'),
        'app_id' => env('FACEBOOK_APP_ID'),
        'app_secret' => env('FACEBOOK_APP_SECRET'),
    ],

    'instagram' => [
        'graph_version' => env('INSTAGRAM_GRAPH_VERSION') ?: env('FACEBOOK_GRAPH_VERSION', 'v27.0'),
        'access_token' => env('INSTAGRAM_ACCESS_TOKEN') ?: env('FACEBOOK_ACCESS_TOKEN'),
        'access_token_type' => env('INSTAGRAM_ACCESS_TOKEN_TYPE') ?: env('FACEBOOK_ACCESS_TOKEN_TYPE', 'user'),
        'app_id' => env('INSTAGRAM_APP_ID') ?: env('FACEBOOK_APP_ID'),
        'app_secret' => env('INSTAGRAM_APP_SECRET') ?: env('FACEBOOK_APP_SECRET'),
    ],

];
