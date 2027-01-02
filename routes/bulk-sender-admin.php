<?php

declare(strict_types=1);

/*
|------------------------------------------------------------------------------
| Growth & Marketing -> Marketing Emails -> Sender (2 January 2027)
|------------------------------------------------------------------------------
|
| The separate bulk email server marketing campaigns send through. Mounted
| inside the admin-api group in routes/web.php (auth:admin, NoStoreAdminApi).
| Capability marketing.email.sender (App\Support\AdminCapabilities): the
| owner only, it holds a server password. Never under /api.
*/

use App\Http\Controllers\Admin\BulkSenderApiController;
use Illuminate\Support\Facades\Route;

Route::get('/bulk-sender', [BulkSenderApiController::class, 'show'])->name('admin.bulk-sender.show');
Route::post('/bulk-sender', [BulkSenderApiController::class, 'save'])->middleware('throttle:30,1')->name('admin.bulk-sender.save');
Route::post('/bulk-sender/forget-password', [BulkSenderApiController::class, 'forgetPassword'])->middleware('throttle:10,1')->name('admin.bulk-sender.forget');
Route::post('/bulk-sender/test', [BulkSenderApiController::class, 'test'])->middleware('throttle:10,1')->name('admin.bulk-sender.test');
Route::post('/bulk-sender/test-email', [BulkSenderApiController::class, 'testEmail'])->middleware('throttle:5,1')->name('admin.bulk-sender.test-email');
Route::get('/bulk-sender/dns', [BulkSenderApiController::class, 'dns'])->middleware('throttle:20,1')->name('admin.bulk-sender.dns');
