<?php

declare(strict_types=1);

/*
|------------------------------------------------------------------------------
| Store -> Orders -> (an order) -> Shipping -> "Ask to confirm address" (4 Dec 2026)
|------------------------------------------------------------------------------
|
| Mounted by routes/web.php inside the guarded admin-api group, beside the
| "Ask for UAE number" line. orders.manage (AdminCapabilities, and checked again
| in the controller).
|
| Shipped with 2028_03_01_100100_clear_caches_order_address_request.php.
*/

use App\Http\Controllers\Admin\OrderAddressRequestController;
use Illuminate\Support\Facades\Route;

Route::post('/orders/{id}/address-request', [OrderAddressRequestController::class, 'send'])->whereNumber('id')->middleware('throttle:20,1');
