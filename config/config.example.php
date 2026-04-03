<?php
return [
    'db' => [
        'host' => '127.0.0.1',
        'port' => '3306',
        'database' => 'your_database_name',
        'username' => 'your_database_user',
        'password' => 'your_database_password',
        'charset' => 'utf8mb4',
    ],

    'api' => [
        'gemini_api_key' => 'your_gemini_api_key',
        'openai_api_key' => 'your_openai_api_key',
        'linepay_channel_id' => 'your_linepay_channel_id',
        'linepay_channel_secret' => 'your_linepay_channel_secret',
    ],

    'ngrok' => [
        'use_ngrok' => false,
        'url' => 'https://your-ngrok-url.ngrok-free.app',
    ],
];