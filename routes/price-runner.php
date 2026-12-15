<?php

declare(strict_types=1);

use App\Http\Controllers\PriceRunner\RunnerController;
use Illuminate\Support\Facades\Route;

/*
|------------------------------------------------------------------------------
| Prices Updates: the owner's Mac runner (tools/price-runner) for Noon and Amazon
|------------------------------------------------------------------------------
|
| Required from routes/web.php INSIDE the `Route::withoutMiddleware(SeoFilesController::STATELESS)` group: a machine
| with a signing secret, not a browser -- no session, no cookie, no CSRF. Every call is HMAC-signed with a 5-minute
| window and a one-time nonce (App\Services\PriceWatch\RunnerAuth). Nothing here returns shop data beyond the watched
| products' Noon / Amazon links, and only to a signed caller. Throttled per address.
|
|   POST price-runner/v1/wanted   (once a minute: is there work?)
|   POST price-runner/v1/start
|   POST price-runner/v1/suggest
|   POST price-runner/v1/results
|   POST price-runner/v1/finish
*/

Route::prefix('price-runner/v1')->middleware('throttle:60,1,price-runner')->group(function () {
    Route::post('/wanted', [RunnerController::class, 'wanted']);
    Route::post('/start', [RunnerController::class, 'start']);
    Route::post('/suggest', [RunnerController::class, 'suggest']);
    Route::post('/results', [RunnerController::class, 'results']);
    Route::post('/finish', [RunnerController::class, 'finish']);
});
