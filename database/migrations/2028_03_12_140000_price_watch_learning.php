<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * (16 Dec 2026) Prices Updates learns from the owner. "the system must train itself":
 *
 *   price_watch_decisions   every Confirm / Wrong match the owner gives a suggested or auto-matched page, per site.
 *                           A site whose suggestions the owner keeps confirming earns trust (Learning::trusted()).
 *   price_watch_links.learned  a page the system confirmed itself, because the site is trusted and the match was
 *                           exact (every word both ways, same size). Wrong match undoes it and costs the site trust.
 *   price_watch_links.misses   reads in a row that found the page gone; at 3 the link is dropped and searched again.
 *   price_watch_searches.misses  searches in a row that found nothing; each one waits twice as long before the next.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('price_watch_decisions')) {
            Schema::create('price_watch_decisions', function (Blueprint $t) {
                $t->id();
                $t->string('platform', 16);
                $t->boolean('right');
                $t->timestamp('created_at')->nullable();
                $t->index(['platform', 'id']);
            });
        }
        if (! Schema::hasColumn('price_watch_links', 'learned')) {
            Schema::table('price_watch_links', function (Blueprint $t) {
                $t->boolean('learned')->default(false);
            });
        }
        if (! Schema::hasColumn('price_watch_links', 'misses')) {
            Schema::table('price_watch_links', function (Blueprint $t) {
                $t->unsignedTinyInteger('misses')->default(0);
            });
        }
        if (! Schema::hasColumn('price_watch_searches', 'misses')) {
            Schema::table('price_watch_searches', function (Blueprint $t) {
                $t->unsignedSmallInteger('misses')->default(1);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('price_watch_decisions');
        foreach ([['price_watch_links', 'learned'], ['price_watch_links', 'misses'], ['price_watch_searches', 'misses']] as [$table, $col]) {
            if (Schema::hasColumn($table, $col)) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn($col));
            }
        }
    }
};
