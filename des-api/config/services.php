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

    // Separate external Game system (whack-a-mole / prize wheel). Leave blank to show
    // "Integration unavailable / Not connected" in the Admin Dashboard -- never fake results.
    'game_system' => [
        'url' => env('GAME_SYSTEM_API_URL'),
        'key' => env('GAME_SYSTEM_API_KEY'),
    ],

    // Separate external Evaluation system. Leave blank to show "Not connected" -- never fake data.
    'evaluation_system' => [
        'url' => env('EVALUATION_SYSTEM_API_URL'),
        'key' => env('EVALUATION_SYSTEM_API_KEY'),
    ],

];
