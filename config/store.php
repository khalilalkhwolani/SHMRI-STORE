<?php

use App\Services\Payments\FakePaymentProvider;

return [
    'name' => env('STORE_NAME', 'الشمري للبلاستيك'),
    'legal_name' => env('STORE_LEGAL_NAME'),
    'english_name' => env('STORE_ENGLISH_NAME', 'AL SHAMRI PLASTIC'),
    'currency' => env('STORE_CURRENCY', 'SAR'),
    'timezone' => env('STORE_TIMEZONE', 'Asia/Riyadh'),
    'mode' => env('STORE_MODE', 'inquiry'),
    'sales_enabled' => (bool) env('STORE_SALES_ENABLED', false),
    // Demo seed data is development/testing only and off unless explicitly enabled.
    'seed_demo' => (bool) env('STORE_SEED_DEMO', false),
    // Local folder the initial-catalog import command reads product photos from.
    'initial_catalog_path' => env('STORE_INITIAL_CATALOG_PATH'),
    // Payment provider registry (see PaymentProviderRegistry). Only the
    // development fake is registered; it is hard-blocked in production.
    // A real provider is added here (key => class) only after merchant
    // contracting/approval; none is active by default.
    'payment_providers' => [
        'fake' => [
            'class' => FakePaymentProvider::class,
            'production_allowed' => false,
        ],
    ],
    // Stock issue (dispatch) guards. Safe defaults: the order must be
    // confirmed, and prepaid methods must be fully paid before goods leave.
    // Cash on delivery is exempt from the paid requirement by definition
    // (payment is collected at receipt); remove it from the list only if
    // the merchant decides otherwise. Comma-separated method keys.
    'dispatch' => [
        'require_confirmed_order' => (bool) env('STORE_DISPATCH_REQUIRE_CONFIRMED', true),
        'require_paid_except_methods' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('STORE_DISPATCH_PAID_EXCEPT_METHODS', 'cash_on_delivery'))
        ))),
    ],
    'payments' => [
        // Re-initiating the same order/provider/amount within this window
        // returns the existing pending attempt instead of creating a new one.
        'attempt_dedupe_window_minutes' => (int) env('STORE_PAYMENT_DEDUPE_WINDOW_MINUTES', 30),
    ],
    'contact' => [
        'phone' => env('STORE_PHONE'),
        'email' => env('STORE_EMAIL'),
        'address' => env('STORE_ADDRESS'),
    ],
];
