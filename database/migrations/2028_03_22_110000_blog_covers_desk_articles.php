<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * COVERS FOR THE SEO DESK'S ARTICLES, AND THEIR TITLES WITHOUT THE CARD LABEL
 * (the owner, 29 December 2026: "the seo desks, the new articles don't have any
 * images. it has generic some artwork that's it ... design the posters etc for
 * the blogs according to the content").
 *
 * Nine articles the SEO Desk published had no cover, so the article page, the
 * Journal and "More from the Journal" drew the ✨ placeholder. Each now has a
 * 1600x800 poster designed from its own subject and the products it names
 * (photos from the shop's own product pages), shipped in resources/blog-covers/
 * and copied to uploads/blog-covers/ in the web root. A cover is set only on an
 * article that still has none, so a cover the owner chose is never replaced.
 *
 * Four titles still carried the desk card's label ("New article: ...",
 * "Routine guide: ..."), because the desk used the card title as the article
 * title. Each is rewritten only while it is exactly what the desk wrote.
 *
 * Safe on a shop that has moved on: by slug; a missing article is skipped;
 * running it twice changes nothing. Caches flushed.
 */
return new class extends Migration
{
    /** slug => poster file in resources/blog-covers/ */
    private const COVERS = [
        'best-korean-eye-cream-dark-circles-uae' => 'best-korean-eye-cream-dark-circles-uae.webp',
        'best-korean-sunscreen-for-oily-skin-uae' => 'best-korean-sunscreen-for-oily-skin-uae.webp',
        'korean-hair-scalp-care-routine-uae' => 'korean-hair-scalp-care-routine-uae.webp',
        'korean-skincare-routine-dehydrated-skin-uae' => 'korean-skincare-routine-dehydrated-skin-uae.webp',
        'korean-skincare-routine-oily-acne-prone-skin-uae' => 'korean-skincare-routine-oily-acne-prone-skin-uae.webp',
        'korean-skincare-routine-sensitive-skin-uae' => 'korean-skincare-routine-sensitive-skin-uae.webp',
        'korean-anti-ageing-skincare-routine-uae' => 'korean-anti-ageing-skincare-routine-uae.webp',
        'korean-cleansing-oil-vs-balm-uae' => 'korean-cleansing-oil-vs-balm-uae.webp',
        'korean-skincare-routine-ramadan-uae' => 'korean-skincare-routine-ramadan-uae.webp',
    ];

    /** slug => [the title the desk wrote, the article's own title] */
    private const TITLES = [
        'best-korean-sunscreen-for-oily-skin-uae' => ['New article: the best Korean sunscreens for oily skin in UAE heat', 'The Best Korean Sunscreens for Oily Skin in UAE Heat'],
        'korean-skincare-routine-dehydrated-skin-uae' => ['Routine guide: Korean routine for dehydrated skin from AC and UAE winter', 'A Korean Routine for Dehydrated Skin from AC and UAE Winter'],
        'korean-skincare-routine-oily-acne-prone-skin-uae' => ['Routine guide: Korean skincare for oily, breakout-prone skin in UAE heat', 'Korean Skincare for Oily, Breakout-Prone Skin in UAE Heat'],
        'korean-skincare-routine-sensitive-skin-uae' => ['Routine guide: Korean skincare for sensitive, redness-prone skin in the UAE', 'Korean Skincare for Sensitive, Redness-Prone Skin in the UAE'],
    ];

    public const DIR = 'uploads/blog-covers';

    public function up(): void
    {
        if (! Schema::hasTable('posts')) {
            return;
        }

        $covers = 0;
        $titles = 0;

        foreach (self::COVERS as $slug => $file) {
            $post = DB::table('posts')->where('slug', $slug)->first(['id', 'cover']);

            if ($post === null || trim((string) $post->cover) !== '' || ($rel = $this->ship($file)) === null) {
                continue;
            }

            $covers += DB::table('posts')->where('id', $post->id)->where(fn ($q) => $q->whereNull('cover')->orWhere('cover', ''))
                ->update(['cover' => '/'.$rel, 'updated_at' => now()]);
        }

        foreach (self::TITLES as $slug => [$was, $now]) {
            $titles += DB::table('posts')->where('slug', $slug)->where('title', $was)->update(['title' => $now, 'updated_at' => now()]);
        }

        try {
            foreach (['kbb.home.posts'] as $key) {
                Cache::forget($key);
            }
        } catch (\Throwable) {
            // Expires on its own.
        }

        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            echo "Journal: {$covers} cover(s) set, {$titles} title(s) cleaned.\n";
        }
    }

    /** Only undoes what this wrote and nobody changed since. */
    public function down(): void
    {
        if (! Schema::hasTable('posts')) {
            return;
        }

        foreach (self::COVERS as $slug => $file) {
            DB::table('posts')->where('slug', $slug)->where('cover', '/'.self::DIR.'/'.$file)->update(['cover' => null]);
        }

        foreach (self::TITLES as $slug => [$was, $now]) {
            DB::table('posts')->where('slug', $slug)->where('title', $now)->update(['title' => $was]);
        }
    }

    /** Copies the poster into the web root once; the relative path, or null when it could not be written. */
    private function ship(string $file): ?string
    {
        $src = resource_path('blog-covers/'.$file);
        $rel = self::DIR.'/'.$file;
        $dest = rtrim(public_path(), '/').'/'.$rel;

        if (! is_file($src)) {
            return null;
        }

        if (! is_file($dest)) {
            $dir = dirname($dest);

            if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
                return null;
            }

            $tmp = $dest.'.'.getmypid().'.part';

            if (! @copy($src, $tmp) || ! @rename($tmp, $dest)) {
                @unlink($tmp);

                return null;
            }

            @chmod($dest, 0644);
        }

        try {
            if (class_exists(\App\Support\MediaRegistrar::class)) {
                \App\Support\MediaRegistrar::record($rel, $file, 'image/webp');
            }
        } catch (\Throwable) {
            // The media library listing is a convenience; the cover works without it.
        }

        return $rel;
    }
};
