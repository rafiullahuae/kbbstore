<?php

declare(strict_types=1);

/*
|------------------------------------------------------------------------------
| The owner app (Lane MAC) — a PIN-unlocked phone app at a secret address
|------------------------------------------------------------------------------
|
| CLAUDE.md forbids a lane to edit routes/web.php, so tools/mac-wire.php writes
| ONE line at the TOP LEVEL of web.php (not inside the admin group: the app has
| its own guard), directly above the admin login routes:
|
|     require __DIR__.'/owner-app.php';   // the owner app at its secret address (Lane MAC)
|
| The address is OwnerAppPath::current() — KBB_OWNER_APP_PATH in .env, else
| the `owner_app_path` setting the migration generated. With neither, NOTHING
| is registered: the app fails closed rather than falling back to a word.
| Every address carries an underscore, which PageController::slugPattern()
| cannot match, so the root-level article route can never shadow it however
| this file is ordered against it.
|
| NO SESSION, NO SHOP COOKIES. The five session/cookie/CSRF classes are taken
| off (the same list the crawl files drop): the app's guard is its own two
| HttpOnly cookies, scoped to this path (App\Services\OwnerApp\OwnerAppAuth),
| and its CSRF is an HMAC header checked by OwnerAppSession. Nothing here
| shares a cookie with the admin or the storefront.
|
| Paths, with {app} the secret segment:
|
|     GET  /{app}                         the shell (no data in it)
|     GET  /{app}/manifest.webmanifest    PWA manifest, scope = /{app}/
|     GET  /{app}/sw.js                   service worker, scope = /{app}/
|     GET  /{app}/icons/{name}.png        the owner's uploaded icon (Lane IC)
|     GET  /{app}/api/state               not enrolled / PIN / unlocked
|     POST /{app}/api/enrol               email + PIN, first use on a device
|     POST /{app}/api/unlock              PIN on an enrolled device
|     POST /{app}/api/passkey/start       Face ID / fingerprint challenge (Lane BIO)
|     POST /{app}/api/passkey/unlock      Face ID / fingerprint answer -> session
|   behind the PIN (OwnerAppSession), then the Customise-app switches
|   (OwnerAppUiGate: a screen or function switched off is 403 `off`, Lane OA4),
|   then the capability per action:
|     POST /{app}/api/lock                                -
|     POST /{app}/api/forget                              -
|     POST /{app}/api/passkey/new, /save, /off            - (Lane BIO, this device only)
|     GET  /{app}/api/dashboard                           orders.view (+ analytics.view for money)
|     GET  /{app}/api/orders                              orders.view
|     GET  /{app}/api/orders/{id}                         orders.view
|     POST /{app}/api/orders-bulk-status                  orders.manage
|     POST /{app}/api/orders/{id}/status                  orders.manage
|     POST /{app}/api/orders/{id}/notes                   orders.manage
|     POST /{app}/api/orders/{id}/mark-paid               orders.payment
|     POST /{app}/api/orders/{id}/pay-link                orders.paylink (Lane OL)
|     GET  /{app}/api/orders/{id}/quiqup                  quiqup.view (19 Dec)
|     POST /{app}/api/orders/{id}/quiqup/preview|schedule|step|cancel|rebook  quiqup.ship
|     POST /{app}/api/orders/{id}/quiqup/refresh          quiqup.view (29 Dec)
|     GET  /{app}/api/orders/{id}/quiqup/label            quiqup.ship (29 Dec, the PDF)
|     GET  /{app}/api/orders/{id}/address                 orders.edit (29 Dec)
|     POST /{app}/api/orders/{id}/address                 orders.edit (29 Dec)
|     GET  /{app}/api/products                            catalog.view
|     GET  /{app}/api/products/{id}                       catalog.view
|     POST /{app}/api/products/{id}                       catalog.manage
|     GET  /{app}/api/categories                          catalog.view
|     GET  /{app}/api/customers                           customers.view
|     GET  /{app}/api/customers/{id}                      customers.view
|     GET  /{app}/api/carts                               carttracking.view (Lane QK10)
|     GET  /{app}/api/carts/{id}/journey                  carttracking.view (Lane CJ)
|     GET  /{app}/api/gifts, /api/gifts/products, /api/gifts/clicks  freegifts.view (Lane OAG; clicks 2.60.628)
|     POST /{app}/api/gifts/mode, /api/gifts/ranges[/{id}[/delete|/move]]  freegifts.manage (move: Lane GRD)
|     POST /{app}/api/gifts/products/{id}/gift-stock  freegifts.manage (Lane GST)
|     POST /{app}/api/gifts/products/{id}/delete      freegifts.manage (Lane GSX)
|     GET  /{app}/api/prices, /api/prices/status      prices.view (Lane PRICES)
|     POST /{app}/api/prices/run, /api/prices/actions[/{batch}/undo]  prices.manage (Lane PRICES)
|     GET  /{app}/api/changes                             (filtered per capability)
|     GET  /{app}/api/notifications                       (filtered per capability)
|     POST /{app}/api/push, /api/push/off, /api/push/test -
|     POST /{app}/api/notify                              -
|
|     ANY  /{app}/{anything else}         404 JSON, with the app's headers
|
| OWN HOST (Lane SEC, optional). With `owner_app_host` set under Users & Roles
| → Owner app, the group below is registered with ->domain(host) ONLY: the
| secret path on the shop's own host answers nothing at all, and the app's
| host-only cookies belong to that host alone. Empty (the default) changes
| nothing.
|
| Shipped with 2027_08_25_100200_clear_caches_owner_app.php: a route added to a
| cached route table does not exist until the cache is cleared.
*/

use App\Http\Controllers\OwnerApp\AppController;
use App\Http\Controllers\OwnerApp\CustomersController;
use App\Http\Controllers\OwnerApp\DashboardController;
use App\Http\Controllers\OwnerApp\LiveController;
use App\Http\Controllers\OwnerApp\OrdersController;
use App\Http\Controllers\OwnerApp\ProductsController;
use App\Http\Middleware\OwnerAppHeaders;
use App\Http\Middleware\OwnerAppSession;
use App\Services\OwnerApp\OwnerAppPath;
use Illuminate\Support\Facades\Route;

$ownerAppPath = OwnerAppPath::current();

$ownerAppHost = OwnerAppPath::host();

if ($ownerAppPath !== null) {
    $ownerAppGroup = Route::prefix($ownerAppPath);
    if ($ownerAppHost !== null) {
        $ownerAppGroup->domain($ownerAppHost);
    }
    $ownerAppGroup
        ->withoutMiddleware(\App\Http\Controllers\Store\SeoFilesController::STATELESS)
        ->middleware(OwnerAppHeaders::class)
        ->name('owner-app.')
        ->group(function () {
            Route::get('/', [AppController::class, 'shell'])->name('shell');
            Route::get('/manifest.webmanifest', [AppController::class, 'manifest'])->defaults('oa_revalidate', true)->name('manifest');
            Route::get('/sw.js', [AppController::class, 'worker'])->defaults('oa_revalidate', true)->name('worker');
            // The owner's uploaded icon and favicon (Lane IC): under the app's own
            // address, so they answer on its own host too. Allowlisted names.
            Route::get('/icons/{oa_icon}.png', [AppController::class, 'icon'])->where('oa_icon', '[a-z0-9-]{1,20}')->defaults('oa_revalidate', true)->name('icon');

            Route::get('/api/state', [AppController::class, 'state'])->middleware('throttle:120,1,oa-state')->name('state');
            Route::post('/api/enrol', [AppController::class, 'enrol'])->middleware('throttle:20,1,oa-enrol')->name('enrol');
            Route::post('/api/unlock', [AppController::class, 'unlock'])->middleware('throttle:30,1,oa-unlock')->name('unlock');
            // Face ID / fingerprint (Lane BIO): a challenge for this device's
            // credential, then the signed answer -> the PIN's own session.
            Route::post('/api/passkey/start', [AppController::class, 'passkeyStart'])->middleware('throttle:30,1,oa-pk-start')->name('passkey.start');
            Route::post('/api/passkey/unlock', [AppController::class, 'passkeyUnlock'])->middleware('throttle:30,1,oa-pk-unlock')->name('passkey.unlock');

            Route::prefix('api')->middleware([OwnerAppSession::class, \App\Http\Middleware\OwnerAppUiGate::class, 'throttle:300,1,oa-api'])->group(function () {
                Route::post('/lock', [AppController::class, 'lock'])->name('lock');
                Route::post('/forget', [AppController::class, 'forget'])->name('forget');
                // Face ID / fingerprint on this device (Lane BIO): only an unlocked session makes or removes it.
                Route::post('/passkey/new', [AppController::class, 'passkeyNew'])->middleware('throttle:20,1,oa-pk-new')->name('passkey.new');
                Route::post('/passkey/save', [AppController::class, 'passkeySave'])->middleware('throttle:20,1,oa-pk-save')->name('passkey.save');
                Route::post('/passkey/off', [AppController::class, 'passkeyOff'])->name('passkey.off');

                Route::get('/dashboard', DashboardController::class)->name('dashboard');

                Route::get('/orders', [OrdersController::class, 'index'])->name('orders');
                Route::get('/orders/{id}', [OrdersController::class, 'show'])->whereNumber('id')->name('order');
                Route::post('/orders-bulk-status', [OrdersController::class, 'bulkStatus'])->name('orders.bulk');
                Route::post('/orders/{id}/status', [OrdersController::class, 'status'])->whereNumber('id')->name('order.status');
                Route::post('/orders/{id}/notes', [OrdersController::class, 'note'])->whereNumber('id')->name('order.note');
                Route::post('/orders/{id}/mark-paid', [OrdersController::class, 'markPaid'])->whereNumber('id')->name('order.paid');
                // (Lane OL) "Send order link": the admin's own OrderPayLinkController::share(), orders.paylink.
                Route::post('/orders/{id}/pay-link', [OrdersController::class, 'payLink'])->whereNumber('id')->middleware('throttle:30,1,oa-paylink')->name('order.paylink');
                // (19 Dec) Schedule with Quiqup from the app: the admin's own QuiqupShipController, quiqup.view / quiqup.ship.
                Route::get('/orders/{id}/quiqup', [\App\Http\Controllers\OwnerApp\QuiqupController::class, 'card'])->whereNumber('id')->name('order.quiqup');
                Route::post('/orders/{id}/quiqup/preview', [\App\Http\Controllers\OwnerApp\QuiqupController::class, 'preview'])->whereNumber('id')->name('order.quiqup.preview');
                Route::post('/orders/{id}/quiqup/schedule', [\App\Http\Controllers\OwnerApp\QuiqupController::class, 'schedule'])->whereNumber('id')->middleware('throttle:20,1,oa-quiqup')->name('order.quiqup.schedule');
                Route::post('/orders/{id}/quiqup/step', [\App\Http\Controllers\OwnerApp\QuiqupController::class, 'step'])->whereNumber('id')->middleware('throttle:30,1,oa-quiqup-step')->name('order.quiqup.step');
                // (29 Dec) the rest of the admin's Delivery card: cancel, re-book, refresh from Quiqup, the label PDF.
                Route::post('/orders/{id}/quiqup/cancel', [\App\Http\Controllers\OwnerApp\QuiqupController::class, 'cancel'])->whereNumber('id')->middleware('throttle:20,1,oa-quiqup')->name('order.quiqup.cancel');
                Route::post('/orders/{id}/quiqup/rebook', [\App\Http\Controllers\OwnerApp\QuiqupController::class, 'rebook'])->whereNumber('id')->middleware('throttle:20,1,oa-quiqup')->name('order.quiqup.rebook');
                Route::post('/orders/{id}/quiqup/refresh', [\App\Http\Controllers\OwnerApp\QuiqupController::class, 'refresh'])->whereNumber('id')->middleware('throttle:30,1,oa-quiqup-step')->name('order.quiqup.refresh');
                Route::get('/orders/{id}/quiqup/label', [\App\Http\Controllers\OwnerApp\QuiqupController::class, 'label'])->whereNumber('id')->middleware('throttle:20,1,oa-quiqup-label')->name('order.quiqup.label');
                // (29 Dec) Edit address on any order: the admin's own AdminOrderController::updateAddress(), orders.edit.
                Route::get('/orders/{id}/address', [OrdersController::class, 'addressForm'])->whereNumber('id')->name('order.address.form');
                Route::post('/orders/{id}/address', [OrdersController::class, 'saveAddress'])->whereNumber('id')->middleware('throttle:30,1,oa-address')->name('order.address');

                Route::get('/products', [ProductsController::class, 'index'])->name('products');
                Route::get('/categories', [ProductsController::class, 'categories'])->name('categories');
                Route::get('/products/{id}', [ProductsController::class, 'show'])->whereNumber('id')->name('product');
                Route::post('/products/{id}', [ProductsController::class, 'update'])->whereNumber('id')->name('product.update');

                Route::get('/customers', [CustomersController::class, 'index'])->name('customers');
                Route::get('/customers/{id}', [CustomersController::class, 'show'])->whereNumber('id')->name('customer');

                Route::get('/changes', [LiveController::class, 'changes'])->defaults('oa_passive', true)->name('changes');
                Route::get('/notifications', [LiveController::class, 'notifications'])->name('notifications');

                // Analytics (Lane AN): the console's board, for the phone.
                // analytics.view, checked in the controller (fails closed).
                // The live read is passive: polling it while the screen is open
                // must not keep an idle session unlocked.
                Route::get('/analytics', [\App\Http\Controllers\OwnerApp\AnalyticsController::class, 'summary'])->name('analytics');
                Route::get('/analytics/live', [\App\Http\Controllers\OwnerApp\AnalyticsController::class, 'live'])->defaults('oa_passive', true)->name('analytics.live');
                // Cart tracking (Lane QK10): the console's Carts tab, read-only,
                // for the phone. carttracking.view, checked in the controller.
                Route::get('/carts', [\App\Http\Controllers\OwnerApp\CartsController::class, 'index'])->name('carts');
                Route::get('/carts/{id}/journey', [\App\Http\Controllers\OwnerApp\CartsController::class, 'journey'])->whereNumber('id')->name('carts.journey');
                // Free gifts (Lane OAG): the console's Marketing -> Free gifts ->
                // Ranges & gifts, for the phone. Every one delegates to
                // Admin\FreeGiftsController (one rule); freegifts.view to read
                // and search, freegifts.manage to change, both checked in the
                // controller (fail closed). No polling: read on open and on Sync.
                // Prices Updates (Lane PRICES): the console's report, Start check with its progress, and price
                // actions, through the same services. prices.view / prices.manage, checked in the controller.
                Route::get('/prices', [\App\Http\Controllers\OwnerApp\PricesController::class, 'show'])->name('prices');
                Route::get('/prices/status', [\App\Http\Controllers\OwnerApp\PricesController::class, 'status'])->name('prices.status');
                Route::post('/prices/run', [\App\Http\Controllers\OwnerApp\PricesController::class, 'run'])->middleware('throttle:10,1,oa-prices-run')->name('prices.run');
                Route::post('/prices/actions', [\App\Http\Controllers\OwnerApp\PricesController::class, 'actions'])->middleware('throttle:30,1,oa-prices-actions')->name('prices.actions');
                Route::post('/prices/actions/{batch}/undo', [\App\Http\Controllers\OwnerApp\PricesController::class, 'undo'])->where('batch', '[0-9a-f-]{36}')->name('prices.undo');
                Route::get('/gifts', [\App\Http\Controllers\OwnerApp\GiftsController::class, 'show'])->name('gifts');
                Route::get('/gifts/clicks', [\App\Http\Controllers\OwnerApp\GiftsController::class, 'clicks'])->name('gifts.clicks');
                Route::get('/gifts/products', [\App\Http\Controllers\OwnerApp\GiftsController::class, 'products'])->middleware('throttle:60,1,oa-gift-search')->name('gifts.products');
                Route::post('/gifts/mode', [\App\Http\Controllers\OwnerApp\GiftsController::class, 'mode'])->name('gifts.mode');
                Route::post('/gifts/ranges', [\App\Http\Controllers\OwnerApp\GiftsController::class, 'save'])->name('gifts.create');
                Route::post('/gifts/ranges/{id}', [\App\Http\Controllers\OwnerApp\GiftsController::class, 'save'])->whereNumber('id')->name('gifts.save');
                Route::post('/gifts/ranges/{id}/delete', [\App\Http\Controllers\OwnerApp\GiftsController::class, 'delete'])->whereNumber('id')->name('gifts.delete');
                // (Lane GRD) a gift one step up / down inside its box: the console's move(), freegifts.manage
                Route::post('/gifts/ranges/{id}/move', [\App\Http\Controllers\OwnerApp\GiftsController::class, 'move'])->whereNumber('id')->name('gifts.move');
                // (Lane GST) a product's own gift stock; shipped with ..._clear_caches_owner_app_gift_stock.php
                Route::post('/gifts/products/{id}/gift-stock', [\App\Http\Controllers\OwnerApp\GiftsController::class, 'giftStock'])->whereNumber('id')->name('gifts.giftstock');
                // (Lane GSX) delete a gift-only product; shipped with ..._clear_caches_gift_delete.php
                Route::post('/gifts/products/{id}/delete', [\App\Http\Controllers\OwnerApp\GiftsController::class, 'deleteProduct'])->whereNumber('id')->name('gifts.giftdelete');
                Route::post('/push', [LiveController::class, 'subscribe'])->name('push');
                Route::post('/push/off', [LiveController::class, 'unsubscribe'])->name('push.off');
                Route::post('/push/test', [LiveController::class, 'test'])->middleware('throttle:6,1,oa-push-test')->name('push.test');
                Route::post('/notify', [LiveController::class, 'notify'])->name('notify');
            });

            // LAST: everything else under the secret address (Lane SEC).
            Route::any('/{oa_rest}', [AppController::class, 'missing'])->where('oa_rest', '.*')->name('missing');
        });
}
