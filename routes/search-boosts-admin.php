<?php

declare(strict_types=1);

/*
|------------------------------------------------------------------------------
| Store -> Site Search -> Custom Search (1 January 2027)
|------------------------------------------------------------------------------
|
| Mounted inside the admin-api group in routes/web.php (auth:admin,
| NoStoreAdminApi), next to /site-search. Capability search.boosts
| (App\Support\AdminCapabilities), fails closed for any other role. Never under
| /api: that prefix is public on this shop.
*/

use App\Http\Controllers\Admin\SearchBoostsApiController;
use Illuminate\Support\Facades\Route;

Route::get('/search-boosts', [SearchBoostsApiController::class, 'index'])->name('admin.search-boosts.index');
Route::get('/search-boosts/products', [SearchBoostsApiController::class, 'products'])->middleware('throttle:120,1')->name('admin.search-boosts.products');
Route::get('/search-boosts/preview', [SearchBoostsApiController::class, 'preview'])->middleware('throttle:120,1')->name('admin.search-boosts.preview');
Route::post('/search-boosts', [SearchBoostsApiController::class, 'store'])->middleware('throttle:60,1')->name('admin.search-boosts.store');
Route::put('/search-boosts/{boost}', [SearchBoostsApiController::class, 'update'])->middleware('throttle:60,1')->whereNumber('boost')->name('admin.search-boosts.update');
Route::post('/search-boosts/{boost}/toggle', [SearchBoostsApiController::class, 'toggle'])->middleware('throttle:60,1')->whereNumber('boost')->name('admin.search-boosts.toggle');
Route::delete('/search-boosts/{boost}', [SearchBoostsApiController::class, 'destroy'])->middleware('throttle:60,1')->whereNumber('boost')->name('admin.search-boosts.destroy');
