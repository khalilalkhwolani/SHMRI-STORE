<?php

return [
    'name' => env('STORE_NAME', 'الشمري للبلاستيك'),
    'legal_name' => env('STORE_LEGAL_NAME'),
    'english_name' => env('STORE_ENGLISH_NAME', 'AL SHAMRI PLASTIC'),
    'currency' => env('STORE_CURRENCY', 'SAR'),
    'timezone' => env('STORE_TIMEZONE', 'Asia/Riyadh'),
    'mode' => env('STORE_MODE', 'inquiry'),
    'sales_enabled' => (bool) env('STORE_SALES_ENABLED', false),
    'contact' => [
        'phone' => env('STORE_PHONE'),
        'email' => env('STORE_EMAIL'),
        'address' => env('STORE_ADDRESS'),
    ],
];
