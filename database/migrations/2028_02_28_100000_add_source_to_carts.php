<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * (Lane OLP, 3 Dec 2026) "if order is organic google, then the system must show the first landing page anywhere,
 * like on cart page, on order page etc." Where a cart came from, ON the cart, the way orders.src_channel is on the
 * order: the Source chip's channel and campaign, and the page the visitor landed on (App\Services\Analytics\Landing).
 * Written by CartTracker at the cart's first tracked event from the session's touches -- no query of its own.
 *
 *   ct_src   channel key (Channels::MAP), as orders.src_channel
 *   ct_cmp   utm_campaign, as orders.src_campaign
 *   ct_land  the landing path, cleaned by Tracker::path() (no query string), 191 at most
 *
 * All nullable: the carts already on the server read as "no source recorded" and show nothing. The columns'
 * presence is said ONCE in a setting, so the add-to-cart path asks the settings map it already holds, never the
 * schema.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('carts')) {
            return;
        }

        foreach (['ct_src' => 16, 'ct_cmp' => 100, 'ct_land' => 191] as $col => $len) {
            if (! Schema::hasColumn('carts', $col)) {
                Schema::table('carts', function (Blueprint $t) use ($col, $len) {
                    $t->string($col, $len)->nullable();
                });
            }
        }

        if (Schema::hasTable('settings') && Schema::hasColumn('carts', 'ct_land')) {
            DB::table('settings')->updateOrInsert(['key' => 'cart_source_schema'], ['value' => '1', 'autoload' => true]);
            \Illuminate\Support\Facades\Cache::forget('kbb.settings');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('key', 'cart_source_schema')->delete();
            \Illuminate\Support\Facades\Cache::forget('kbb.settings');
        }

        if (! Schema::hasTable('carts')) {
            return;
        }

        foreach (['ct_src', 'ct_cmp', 'ct_land'] as $col) {
            if (Schema::hasColumn('carts', $col)) {
                Schema::table('carts', function (Blueprint $t) use ($col) {
                    $t->dropColumn($col);
                });
            }
        }
    }
};
