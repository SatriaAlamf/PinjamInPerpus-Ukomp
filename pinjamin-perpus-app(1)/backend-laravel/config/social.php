<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Username
    |--------------------------------------------------------------------------
    |
    | Aturan BR-07..BR-11. Username disimpan lowercase; keunikan dicek
    | case-insensitive agar konsisten di MySQL maupun SQLite.
    |
    */
    'username' => [
        'min' => 3,
        'max' => 30,
        'change_cooldown_days' => 30,
        'reserved' => [
            'admin', 'administrator', 'staff', 'petugas', 'pinjamin',
            'perpustakaan', 'support', 'official', 'moderator', 'system',
            'root', 'api', 'www',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Avatar
    |--------------------------------------------------------------------------
    */
    'avatar' => [
        'disk' => 'public',
        'folder' => 'avatars',
        'max_kb' => 2048,
        'min_px' => 128,
        'max_px' => 2048,
        'mimes' => ['image/jpeg', 'image/png', 'image/webp'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Pagination
    |--------------------------------------------------------------------------
    */
    'pagination' => [
        'per_page' => 20,
        'max' => 50,
    ],

    /*
    |--------------------------------------------------------------------------
    | Feature flag
    |--------------------------------------------------------------------------
    |
    | Dapat dimatikan tanpa rollback skema (Phase 1).
    |
    */
    'enabled' => (bool) env('SOCIAL_ENABLED', true),
];
