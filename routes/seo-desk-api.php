<?php

declare(strict_types=1);

use App\Http\Controllers\SeoDesk\AgentController;
use Illuminate\Support\Facades\Route;

/*
| Store -> SEO Desk: Claude's door. Required from routes/web.php inside the stateless group, beside
| price-runner.php: a machine with the bearer key the owner made with "Connect Claude" -- no session,
| cookie or CSRF. Throttled per address. Nothing here changes the shop.
|
|   POST seo-desk/v1/round   the weekly round, {"round": "...", "proposals": [...]} -> waits for the owner
|   GET  seo-desk/v1/notes   the owner's decisions on earlier ideas (and his reasons)
*/
Route::prefix('seo-desk/v1')->middleware('throttle:30,1,seo-desk')->group(function () {
    Route::post('/round', [AgentController::class, 'round']);
    Route::get('/notes', [AgentController::class, 'notes']);
});
