<?php

declare(strict_types=1);

/*
| Appearance → Banners → Brand banners (16 Dec 2026).
|
| Mounted inside the guarded admin-api group in routes/web.php, beside
| banners-admin.php. Every path is under admin-api/banners/, so the existing
| capability rows apply: GET needs banners.view, every write banners.manage,
| and anything unmapped is refused (AdminCapabilities fails closed).
| Its package ships 2028_03_16_100200_clear_caches_brand_banners.
*/

use App\Http\Controllers\Admin\BrandBannerApiController;
use Illuminate\Support\Facades\Route;

Route::get('/banners/brand', [BrandBannerApiController::class, 'index'])
    ->name('admin.banners.brand.index');

Route::get('/banners/brand/products', [BrandBannerApiController::class, 'products'])
    ->middleware('throttle:60,1')
    ->name('admin.banners.brand.products');

Route::post('/banners/brand/switch', [BrandBannerApiController::class, 'switch'])
    ->middleware('throttle:60,1')
    ->name('admin.banners.brand.switch');

Route::post('/banners/brand/order', [BrandBannerApiController::class, 'order'])
    ->middleware('throttle:60,1')
    ->name('admin.banners.brand.order');

Route::post('/banners/brand', [BrandBannerApiController::class, 'create'])
    ->middleware('throttle:60,1')
    ->name('admin.banners.brand.create');

Route::put('/banners/brand/{banner}', [BrandBannerApiController::class, 'update'])
    ->middleware('throttle:60,1')
    ->whereNumber('banner')
    ->name('admin.banners.brand.update');

Route::delete('/banners/brand/{banner}', [BrandBannerApiController::class, 'destroy'])
    ->middleware('throttle:60,1')
    ->whereNumber('banner')
    ->name('admin.banners.brand.destroy');
