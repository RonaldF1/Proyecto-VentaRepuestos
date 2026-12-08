<?php

return [

    'gemini' => [
        'model' => env('GEMINI_MODEL', 'gemini-2.0-flash'),
        'key'   => env('GEMINI_API_KEY'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 30),
    ],

    'heredado' => [
        'url' => env('HEREDADO_WSDL_URL', 'http://127.0.0.1:8081/index.php'),
        'timeout' => (int) env('HEREDADO_TIMEOUT', 10),
    ],

    'reconciliacion' => [
        'umbral_confianza' => (float) env('RECONCILIACION_UMBRAL', 0.85),
    ],

    'openai' => [
        'key'   => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
    ],

    'conector' => [
        'proveedor' => env('CONECTOR_PROVEEDOR', 'shippo'),
    ],

    'shippo' => [
        'key' => env('SHIPPO_API_KEY'),
        'url' => env('SHIPPO_API_URL', 'https://api.goshippo.com'),
    ],

    'woocommerce' => [
        'url'    => env('WOOCOMMERCE_URL'),
        'key'    => env('WOOCOMMERCE_KEY'),
        'secret' => env('WOOCOMMERCE_SECRET'),
    ],

    'webhook' => [
        'secret' => env('WC_WEBHOOK_SECRET'),
    ],

];
