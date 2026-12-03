<?php

declare(strict_types=1);

/*
|------------------------------------------------------------------------------
| The order-received page's address check (3 Dec 2026)
|------------------------------------------------------------------------------
| A paid order's shopper corrects the delivery address on the thank-you page.
| Web group (session + CSRF); the gate is CheckoutController::mayViewOrder().
| Ten a minute per address is far above a person and a ceiling for a script.
| Required once from routes/web.php beside order-received.php.
*/

use Illuminate\Support\Facades\Route;

Route::post('/checkout/success/address', [\App\Http\Controllers\Store\OrderAddressController::class, 'update'])
    ->middleware('throttle:10,1')
    ->name('checkout.order-address');
