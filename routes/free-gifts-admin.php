<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\FreeGiftsController;
use Illuminate\Support\Facades\Route;

/*
|------------------------------------------------------------------------------
| Growth & Marketing → Free gifts  (Lane FG)
|------------------------------------------------------------------------------
|
| Required from routes/web.php inside the guarded `admin-api` group -- `web`,
| `auth:admin`, NoStoreAdminApi, EnforceAdminCapability -- beside
| push-admin.php:
|
|     require __DIR__.'/free-gifts-admin.php';
|
| Paths (all under /admin-api) and their capability (AdminCapabilities::RULES):
|
|   freegifts.view    GET  free-gifts, free-gifts/products, free-gifts/stats, free-gifts/clicks,
|                          free-gifts/brands  (the last two: Lane FG2)
|   freegifts.manage  POST free-gifts/switch, free-gifts/settings, free-gifts/testers,
|                     POST free-gifts/extras (Lane GBX, Gift box popups),
|                     POST free-gifts/ranges, free-gifts/ranges/order,
|                     POST free-gifts/ranges/{id}/move (Lane GRD, a gift up / down in its box),
|                     PUT/DELETE free-gifts/ranges/{id},
|                     POST free-gifts/products, free-gifts/products/{id}/gift-only,
|                     POST free-gifts/products/{id}/gift-stock (Lane GST)
|                     DELETE free-gifts/products/{id} (Lane GSX, gift-only products only)
|
| Fails closed: a verb not listed is manage. Nothing here is on /api/*.
| Shipped with 2027_11_22_100200_clear_caches_free_gifts.php; Lane FG2's two
| GETs with 2027_11_23_100000_clear_caches_free_gifts_admin.php.
*/

Route::prefix('free-gifts')->group(function () {
    Route::get('/', [FreeGiftsController::class, 'show']);
    Route::get('/products', [FreeGiftsController::class, 'products'])->middleware('throttle:60,1,free-gifts-search');
    Route::get('/stats', [FreeGiftsController::class, 'stats']);
    Route::get('/clicks', [FreeGiftsController::class, 'clicks']);
    Route::get('/brands', [FreeGiftsController::class, 'brands']);

    Route::post('/switch', [FreeGiftsController::class, 'switch']);
    Route::post('/settings', [FreeGiftsController::class, 'settings']);
    Route::post('/testers', [FreeGiftsController::class, 'testers']);
    Route::post('/extras', [FreeGiftsController::class, 'extras']);
    Route::post('/ranges', [FreeGiftsController::class, 'saveRange']);
    Route::post('/ranges/order', [FreeGiftsController::class, 'order']);
    Route::put('/ranges/{id}', [FreeGiftsController::class, 'saveRange'])->whereNumber('id');
    Route::delete('/ranges/{id}', [FreeGiftsController::class, 'deleteRange'])->whereNumber('id');
    // (Lane GRD) one gift one step up or down inside its box; shipped with ..._clear_caches_gift_order.php
    Route::post('/ranges/{id}/move', [FreeGiftsController::class, 'move'])->whereNumber('id');
    Route::post('/products', [FreeGiftsController::class, 'createProduct']);
    Route::post('/products/{id}/gift-only', [FreeGiftsController::class, 'giftOnly'])->whereNumber('id');
    // (Lane GST) a product's own gift stock, set inline on Gift products; shipped with ..._clear_caches_gift_stock.php
    Route::post('/products/{id}/gift-stock', [FreeGiftsController::class, 'giftStock'])->whereNumber('id');
    // (Lane GSX) delete a gift-only product; shipped with ..._clear_caches_gift_delete.php
    Route::delete('/products/{id}', [FreeGiftsController::class, 'deleteProduct'])->whereNumber('id');
});
