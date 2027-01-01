<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Store -> Site Search -> Custom Search (the owner, 1 January 2027): "set the
 * search keywords and additional results against that keyword ... if keyword
 * people type long but having our set words, like Best Hair serum ... the
 * additional results which we set should come as mixed."
 *
 * One row per rule: the phrases that trigger it, the products it adds (in the
 * owner's order), where they go, and whether it is on. JSON columns keep a rule
 * one row, so the storefront reads every rule in ONE statement, once, and then
 * from cache (App\Services\SearchBoosts).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('search_boosts')) {
            return;
        }

        Schema::create('search_boosts', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80)->nullable();
            $t->text('terms');
            $t->text('product_ids');
            $t->string('placement', 10)->default('mixed');
            $t->string('match', 10)->default('contains');
            $t->boolean('enabled')->default(true);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_boosts');
    }
};
