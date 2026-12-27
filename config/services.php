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

    /*
     * Online card payments. Leave the keys empty to switch the feature off:
     * customers then see their invoice without a pay button.
     */
    'stripe' => [
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

    /*
     * The assistant. Which provider and model to use is chosen in
     * Settings; only the keys and addresses live here. Leave them empty
     * and the assistant stays off.
     */
    'ai' => [
        'anthropic' => [
            'key' => env('ANTHROPIC_API_KEY'),
        ],
        'openai' => [
            'key' => env('OPENAI_API_KEY'),
            'url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
        ],
        'deepseek' => [
            'key' => env('DEEPSEEK_API_KEY'),
            'url' => env('DEEPSEEK_BASE_URL', 'https://api.deepseek.com'),
        ],
        'custom' => [
            'key' => env('AI_CUSTOM_KEY'),
            'url' => env('AI_CUSTOM_URL'),
        ],
    ],

    /*
     * Text messages to customers. SMS needs a Twilio phone number.
     * WhatsApp needs a WhatsApp-enabled sender and one approved template
     * per message; the variables each template receives are listed in
     * the README.
     */
    'twilio' => [
        'sid' => env('TWILIO_SID'),
        'token' => env('TWILIO_TOKEN'),
        'from' => env('TWILIO_FROM'),
        'whatsapp_from' => env('TWILIO_WHATSAPP_FROM'),
        'whatsapp_templates' => [
            'checked_in' => env('TWILIO_WHATSAPP_CHECKED_IN'),
            'estimate_ready' => env('TWILIO_WHATSAPP_ESTIMATE_READY'),
            'ready' => env('TWILIO_WHATSAPP_READY'),
            'ready_with_invoice' => env('TWILIO_WHATSAPP_READY_WITH_INVOICE'),
            'review' => env('TWILIO_WHATSAPP_REVIEW'),
        ],
    ],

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

];
