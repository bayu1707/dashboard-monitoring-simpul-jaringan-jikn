<?php

/*
 * Pintu masuk Laravel di Vercel (runtime vercel-php@0.8.0, PHP 8.4).
 * File ini hanya dipakai di Vercel; lokal tetap memakai `php artisan serve`.
 * Sistem berkas Vercel hanya bisa ditulis di /tmp, jadi cache dan log diarahkan ke sana.
 * Nilai yang sudah diisi di Environment Variables Vercel tidak ditimpa.
 */
$defaults = [
    'APP_ENV' => 'production',
    'APP_DEBUG' => 'false',
    'APP_CONFIG_CACHE' => '/tmp/laravel/config.php',
    'APP_EVENTS_CACHE' => '/tmp/laravel/events.php',
    'APP_PACKAGES_CACHE' => '/tmp/laravel/packages.php',
    'APP_ROUTES_CACHE' => '/tmp/laravel/routes.php',
    'APP_SERVICES_CACHE' => '/tmp/laravel/services.php',
    'VIEW_COMPILED_PATH' => '/tmp/laravel/views',
    'CACHE_STORE' => 'array',
    'CACHE_FILE_PATH' => '/tmp/laravel/cache/data',
    'CACHE_FILE_LOCK_PATH' => '/tmp/laravel/cache/locks',
    'SESSION_DRIVER' => 'array',
    'LOG_CHANNEL' => 'stderr',
    // Dashboard di Vercel diakses dari luar localhost.
    'SIKN_API_PUBLIC' => 'true',
];
foreach ($defaults as $name => $value) {
    if (getenv($name) === false) {
        putenv("{$name}={$value}");
        $_ENV[$name] = $value;
        $_SERVER[$name] = $value;
    }
}
foreach (['/tmp/laravel/views', '/tmp/laravel/cache/data'] as $directory) {
    if (! is_dir($directory)) {
        @mkdir($directory, 0775, true);
    }
}

// Tanpa ini Laravel menganggap /api sebagai folder dasar (karena file ini ada di api/), sehingga /api/v1/... jadi 404.
$_SERVER['SCRIPT_FILENAME'] = __DIR__.'/../public/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';

require __DIR__.'/../public/index.php';
