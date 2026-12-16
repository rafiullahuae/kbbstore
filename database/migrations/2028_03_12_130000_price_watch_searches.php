<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * (16 Dec 2026) When the Mac last searched Noon / Amazon for a product it has no page for there. It lived in the cache,
 * and applying an update clears the cache: after 2.60.704 and .705 the Mac searched all 45 unmatched products again,
 * which took a 5-minute run to 11. A product is searched again 6 days after its last search, or at once after the
 * owner calls its suggestion a wrong match.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('price_watch_searches')) {
            Schema::create('price_watch_searches', function (Blueprint $t) {
                $t->id();
                $t->foreignId('product_id')->constrained()->cascadeOnDelete();
                $t->string('platform', 16);
                $t->timestamp('searched_at')->nullable();
                $t->unique(['product_id', 'platform']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('price_watch_searches');
    }
};
