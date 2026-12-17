<?php

declare(strict_types=1);

use App\Http\Controllers\SeoDesk\AgentController;
use Illuminate\Support\Facades\Route;

/*
| Store -> SEO Desk: the research agent's door. Required from routes/web.php inside the stateless group, beside
| price-runner.php: a machine with a bearer key, not a browser (no session, cookie or CSRF). Reads are allowlisted
| fields; the one write only queues proposals for the owner's approval. Throttled per address.
|
|   GET  seo-desk/v1/feed/{part}?page=N   overview | products | posts | pages | gsc | proposals
|   POST seo-desk/v1/proposals            {"batch": "...", "proposals": [...]}
*/
Route::prefix('seo-desk/v1')->middleware('throttle:60,1,seo-desk')->group(function () {
    Route::get('/feed/{part}', [AgentController::class, 'feed'])->where('part', '[a-z]{3,12}');
    Route::post('/proposals', [AgentController::class, 'propose']);
});
