<?php

use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DevelopmentController;
use App\Http\Controllers\Api\V1\SiknApiProbeController;
use Illuminate\Support\Facades\Route;

Route::match(['GET', 'POST', 'PUT'], '/v1/development/{path}', [DevelopmentController::class, 'dispatch'])->where('path', '.*');

// Uji coba API SIKN: hanya lokal (127.0.0.1, APP_ENV local), hanya GET.
Route::get('/v1/sikn-api/coba', SiknApiProbeController::class);

Route::prefix('v1')->controller(DashboardController::class)->group(function () {
    Route::get('/reference-data', 'references');
    Route::get('/institutions', 'institutions');
    Route::get('/institutions/{id}', 'detail')->where('id', '[A-Za-z0-9_-]+');
    Route::get('/geometry/{provinceId}', 'geometry')->where('provinceId', '\d{2}');
    Route::get('/provinces', 'provinces');
    Route::get('/provinces/{provinceId}/regencies', 'regencies')->where('provinceId', '\d{2}');
    Route::get('/dashboard/statistics', 'statistics');
});
