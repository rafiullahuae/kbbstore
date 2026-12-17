<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\SeoDeskController;
use Illuminate\Support\Facades\Route;

/*
| Store -> SEO Desk (owner approvals). Inside the admin-api group; capability seo.desk (AdminCapabilities).
*/
Route::get('/seo-desk', [SeoDeskController::class, 'index']);
Route::post('/seo-desk/key', [SeoDeskController::class, 'newKey']);
Route::delete('/seo-desk/key', [SeoDeskController::class, 'revokeKey']);
Route::post('/seo-desk/import', [SeoDeskController::class, 'import']);
Route::post('/seo-desk/{id}/approve', [SeoDeskController::class, 'approve'])->whereNumber('id');
Route::post('/seo-desk/{id}/reject', [SeoDeskController::class, 'reject'])->whereNumber('id');
