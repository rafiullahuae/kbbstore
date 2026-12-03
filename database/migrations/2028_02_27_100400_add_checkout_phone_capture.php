<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * (3 Dec 2026) "along with email from the checkout page when user enter, i want to store / keep record of phone field
 * too." carts.ct_phone: the phone a shopper typed at checkout, before any order, recorded beside carts.ct_email by
 * the same /api/checkout-contact call (App\Support\CheckoutEmailCapture::capturePhone()). The column's presence is
 * said ONCE in a setting, so pages ask the settings map they already hold, never the schema.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('carts') && ! Schema::hasColumn('carts', 'ct_phone')) {
            Schema::table('carts', function (Blueprint $t) {
                $t->string('ct_phone', 24)->nullable();
            });
        }

        if (Schema::hasTable('settings') && Schema::hasColumn('carts', 'ct_phone')) {
            DB::table('settings')->updateOrInsert(['key' => 'checkout_phone_capture_schema'], ['value' => '1', 'autoload' => true]);
            \Illuminate\Support\Facades\Cache::forget('kbb.settings');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('carts') && Schema::hasColumn('carts', 'ct_phone')) {
            Schema::table('carts', function (Blueprint $t) {
                $t->dropColumn('ct_phone');
            });
        }
        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('key', 'checkout_phone_capture_schema')->delete();
        }
    }
};
