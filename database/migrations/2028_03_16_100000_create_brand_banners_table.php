<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * (16 Dec 2026) Brand banners: one row per product banner, as approved in the
 * preview. Name, link and brand come live from the product; the row holds the
 * banner's own words (English and Arabic), colours, cut-out picture and the
 * ingredient pictures around it. `active` is "show on the website", `position`
 * is the order they rotate in.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('brand_banners')) {
            return;
        }

        Schema::create('brand_banners', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('product_id')->nullable()->index();
            $t->string('word', 16)->default('');
            $t->string('title', 160)->nullable();
            $t->string('title_ar', 160)->nullable();
            $t->string('side', 60)->nullable();
            $t->string('side_ar', 60)->nullable();
            $t->text('description')->nullable();
            $t->text('description_ar')->nullable();
            $t->text('tags')->nullable();
            $t->text('tags_ar')->nullable();
            $t->string('button_url', 500)->nullable();
            $t->string('colors', 120)->nullable();
            $t->string('image', 255)->nullable();
            $t->unsignedSmallInteger('image_w')->default(0);
            $t->unsignedSmallInteger('image_h')->default(0);
            $t->boolean('small')->default(false);
            $t->text('elements')->nullable();
            $t->boolean('active')->default(true);
            $t->unsignedInteger('position')->default(0)->index();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_banners');
    }
};
