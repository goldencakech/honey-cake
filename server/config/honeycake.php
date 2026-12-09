<?php

return [

    'firestore' => [
        'project_id' => env('FIREBASE_PROJECT_ID', 'demo-honeycake'),
        'database' => env('FIRESTORE_DATABASE', '(default)'),
        // Bila diisi (mis. 127.0.0.1:8080), semua request diarahkan ke Firestore Emulator.
        'emulator_host' => env('FIRESTORE_EMULATOR_HOST'),
        // Path file JSON service account untuk Firestore asli.
        'credentials' => env('FIREBASE_CREDENTIALS'),
        'timeout' => (int) env('FIRESTORE_TIMEOUT', 10),
    ],

    'jwt' => [
        'secret' => env('JWT_SECRET'),
        'issuer' => env('JWT_ISSUER', 'honeycake-api'),
        'staff_ttl' => (int) env('JWT_TTL', 28800),
        // JWT pelanggan berakhir sesuai expiresAt sesi ditambah sedikit tenggang.
        'customer_grace' => (int) env('JWT_CUSTOMER_GRACE', 3600),
    ],

    'session' => [
        'ttl_hours' => (int) env('TABLE_SESSION_TTL_HOURS', 4),
        'extend_hours' => (int) env('TABLE_SESSION_EXTEND_HOURS', 2),
        'require_first_order_approval' => (bool) env('REQUIRE_FIRST_ORDER_APPROVAL', false),
        // Pesanan bungkus mandiri dari aplikasi pelanggan (POST /sessions/takeaway).
        // Default mati: bungkus & online dibuat kasir lewat POST /cashier/orders.
        'public_takeaway' => (bool) env('PUBLIC_TAKEAWAY_ENABLED', false),
    ],

    'customer_app_url' => rtrim((string) env('CUSTOMER_APP_URL', 'http://localhost:5173'), '/'),
    'admin_app_url' => rtrim((string) env('ADMIN_APP_URL', 'http://localhost:5174'), '/'),

    'menu_cache_ttl' => (int) env('MENU_CACHE_TTL', 60),

    // Informasi pembayaran statis (tanpa payment gateway).
    'payment_info' => [
        'M_BANKING' => [
            'title' => 'Transfer M-Banking',
            'bank' => env('PAYMENT_BANK_NAME', 'BCA'),
            'accountNumber' => env('PAYMENT_BANK_ACCOUNT', '1234567890'),
            'accountHolder' => env('PAYMENT_BANK_HOLDER', 'HoneyCake Café'),
        ],
        'E_WALLET' => [
            'title' => 'QRIS / E-Wallet',
            'merchant' => env('PAYMENT_QRIS_MERCHANT', 'HONEYCAKE CAFE'),
            'nmid' => env('PAYMENT_QRIS_NMID', 'ID1026000000001'),
        ],
        'CASH' => [
            'title' => 'Bayar di Kasir',
            'note' => 'Silakan menuju kasir dan sebutkan nomor meja Anda.',
        ],
    ],
];
