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

    // Red Enlace (ATC) - Cobro por QR simple.
    // Doc: https://openhub.redenlace.com.bo/es/products/apis-de-cobro-mediante-qr/cobro-por-qr-simple
    'enlace' => [
        // Sandbox: https://atcgwapitest.redenlace.com.bo/sandbox  |  Producción: https://api.redenlace.com.bo
        'base_url' => env('ENLACE_BASE_URL', 'https://atcgwapitest.redenlace.com.bo/sandbox'),

        // Token Basic que entrega ATC (Base64 de client_id:client_secret).
        // Si está vacío se arma con ENLACE_CLIENT_ID + ENLACE_CLIENT_SECRET.
        'basic_token' => env('ENLACE_BASIC_TOKEN'),
        'client_id' => env('ENLACE_CLIENT_ID'),
        'client_secret' => env('ENLACE_CLIENT_SECRET'),

        'establishment_id' => env('ENLACE_ESTABLISHMENT_ID'),
        'establishment_name' => env('ENLACE_ESTABLISHMENT_NAME', 'Solucion Digital'),

        // Validez del QR en segundos (campo "vigencia").
        'qr_validity' => (int) env('ENLACE_QR_VALIDITY', 900),

        // Cómo se manda el token en las llamadas QR. La doc muestra el header "access_token";
        // si ATC pide "Authorization: Bearer", poner "bearer".
        'token_header' => env('ENLACE_TOKEN_HEADER', 'access_token'),

        // URL pública del webhook. Vacío = route('webhooks.enlace'). En local usar un túnel.
        'webhook_url' => env('ENLACE_WEBHOOK_URL'),

        // Prefijo para nuestro numeroReferencia (evita choques entre entornos).
        'reference_prefix' => env('ENLACE_REFERENCE_PREFIX', ''),

        // Zona horaria de las fechas que devuelve Enlace (vienen sin zona).
        'timezone' => env('ENLACE_TIMEZONE', 'America/La_Paz'),

        'timeout' => (int) env('ENLACE_TIMEOUT', 15),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
