<?php

return [
    // Data publik yang sudah disetujui; tidak pernah membaca workbook, .local, atau handoff.
    // Di Vercel data disalin ke backend/dashboard-data saat build (composer run vercel).
    'data_root' => env('DASHBOARD_DATA_ROOT') ?: (is_dir(base_path('dashboard-data/data')) ? base_path('dashboard-data') : base_path('../public')),
    'default_mode' => 'pilot',
    'development_config' => base_path('../.local/development/connection.json'),
    // Opt-in lokal saja. File privat ini tidak termasuk paket Git/clone.
    'sikn_poc_config' => base_path('../.local/sikn-poc/config.json'),
    // API SIKN resmi (sikn.anri.go.id → API → Modul API). Hanya key yang wajib di backend/.env;
    // alamat layanan dan header X-API-Key mengikuti dokumentasi Katalog Modul API SIKN.
    'sikn_api' => [
        'key' => env('SIKN_API_KEY'),
        'base_url' => env('SIKN_API_BASE_URL'),
        'core_url' => env('SIKN_API_CORE_URL'),
        'timeout' => (int) env('SIKN_API_TIMEOUT', 15),
        // Detik data API disimpan di cache file agar halaman tidak memanggil SIKN setiap request.
        'cache_ttl' => (int) env('SIKN_API_CACHE_TTL', 600),
        // false: mode ?data=sikn hanya untuk 127.0.0.1 (uji lokal). true: boleh dibuka di server deploy.
        'public' => (bool) env('SIKN_API_PUBLIC', false),
    ],
];
