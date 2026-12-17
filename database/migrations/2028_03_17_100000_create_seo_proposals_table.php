<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * (17 Dec 2026) Store -> SEO Desk. Every SEO change the research agent suggests
 * (a new article or routine guide, an internal link, a better title and
 * description, a weekly "where we are losing" report) lands here as a
 * proposal. Nothing reaches the shop until the owner approves it.
 *
 * type     article | link | meta | report
 * status   pending | applied | rejected | failed | read
 * payload  the type's validated fields (JSON), written by App\Services\SeoDesk\SeoDesk
 * result   what approving did, or why it could not
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('seo_proposals')) {
            return;
        }

        Schema::create('seo_proposals', function (Blueprint $t) {
            $t->id();
            $t->string('type', 16)->index();
            $t->string('status', 16)->default('pending')->index();
            $t->string('title', 200);
            $t->text('why')->nullable();
            $t->string('keyword', 160)->nullable();
            $t->string('target_type', 16)->nullable();
            $t->unsignedBigInteger('target_id')->nullable();
            $t->string('target_url', 500)->nullable();
            $t->longText('payload')->nullable();
            $t->text('result')->nullable();
            $t->string('batch', 40)->nullable();
            $t->text('note')->nullable();
            $t->unsignedBigInteger('decided_by')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_proposals');
    }
};
