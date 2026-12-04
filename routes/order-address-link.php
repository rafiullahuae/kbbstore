<?php

declare(strict_types=1);

/*
|------------------------------------------------------------------------------
| "Update my address" — correct one order's delivery address from an email (4 Dec 2026)
|------------------------------------------------------------------------------
|
| Mounted by routes/web.php with ONE line, beside order-phone.php, at the
| storefront level (session and CSRF of the `web` stack, no `auth`):
|
|     require __DIR__.'/order-address-link.php';
|
| GET  /order-address   the page the address request email opens
| POST /order-address   save the address
|
| Both take ?order=<number>&t=<signed token> (App\Support\OrderLinks, purpose
| `order.address`, 14 days) and answer a forged, expired or other-order token
| with the same 404. Not under /api/*. Throttled.
|
| Shipped with 2028_03_01_100100_clear_caches_order_address_request.php.
*/

use App\Http\Controllers\Store\OrderAddressLinkController;
use Illuminate\Support\Facades\Route;

Route::get('/order-address', [OrderAddressLinkController::class, 'show'])
    ->middleware('throttle:30,1')
    ->name('order-address');

Route::post('/order-address', [OrderAddressLinkController::class, 'save'])
    ->middleware('throttle:10,1')
    ->name('order-address.save');
