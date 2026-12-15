<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\PricesUpdatesApiController as P;
use Illuminate\Support\Facades\Route;

/*
|------------------------------------------------------------------------------
| Prices Updates (Lane PRICES)
|------------------------------------------------------------------------------
|
| Required from routes/web.php inside the `admin-api` group (web, auth:admin, NoStoreAdminApi,
| EnforceAdminCapability). Capabilities (App\Support\AdminCapabilities), first match wins:
|
|   POST prices-updates/runner-secret          prices.secret  (owner)
|   GET  prices-updates, prices-updates/**      prices.view
|   *    prices-updates/**                      prices.manage
|
| Ships with 2028_03_10_100100_clear_caches_prices_updates.php.
*/

Route::get('/prices-updates', [P::class, 'index']);
Route::get('/prices-updates/status', [P::class, 'status']);
Route::get('/prices-updates/summary', [P::class, 'summary']);
Route::get('/prices-updates/scope/search', [P::class, 'search'])->middleware('throttle:60,1,prices-search');
Route::post('/prices-updates/scope', [P::class, 'scope']);
Route::post('/prices-updates/run', [P::class, 'run'])->middleware('throttle:10,1,prices-run');
Route::post('/prices-updates/settings', [P::class, 'saveSettings']);
Route::post('/prices-updates/links/{product}', [P::class, 'link'])->whereNumber('product');
Route::post('/prices-updates/actions', [P::class, 'actions'])->middleware('throttle:30,1,prices-actions');
Route::post('/prices-updates/actions/{batch}/undo', [P::class, 'undo'])->where('batch', '[0-9a-f-]{36}');
Route::post('/prices-updates/test-email', [P::class, 'testEmail'])->middleware('throttle:5,10,prices-mail');
Route::post('/prices-updates/runner-secret', [P::class, 'runnerSecret'])->middleware('throttle:5,10,prices-secret');
