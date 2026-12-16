<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * (16 Dec 2026) The sixteen brand banners the owner approved in the preview,
 * with their cut-out product pictures and ingredient pictures.
 *
 * The pictures travel in resources/brand-banners/ (a package may not write
 * public/ outside build/) and are copied here into uploads/brand-banners/ in
 * the web root, registered in the media library and given their img-cache
 * copies, the way 2028_03_05_100000_medicube_banner_brand_look does it.
 *
 * Each banner is tied to its product by slug. A slug this shop does not have
 * still gets its row, switched off, so the owner can see it and pick the
 * product. Rows are only seeded into an EMPTY table: running this
 * again never overwrites what the owner has edited.
 *
 * The switch that makes them replace the homepage banner ships OFF: the owner
 * turns it on from Appearance -> Banners to put them live.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('brand_banners')) {
            return;
        }

        $this->ship();

        if (DB::table('brand_banners')->exists()) {
            return;
        }

        $seed = json_decode((string) @file_get_contents(resource_path('brand-banners/seed.json')), true);

        if (! is_array($seed)) {
            return;
        }

        $slugs = array_values(array_filter(array_map(fn ($r) => (string) ($r['slug'] ?? ''), $seed)));
        $ids = DB::table('products')->whereIn('slug', $slugs)->pluck('id', 'slug')->all();
        $now = now();
        $rows = [];

        foreach ($seed as $i => $r) {
            $pid = $ids[$r['slug']] ?? null;
            $els = [];

            foreach ((array) ($r['elements'] ?? []) as $e) {
                $e['src'] = 'uploads/brand-banners/'.basename((string) $e['src']);
                $els[] = $e;
            }

            $rows[] = [
                'product_id' => $pid,
                'word' => (string) $r['word'],
                'title' => (string) $r['title'],
                'title_ar' => (string) $r['title_ar'],
                'side' => (string) $r['side'],
                'side_ar' => (string) $r['side_ar'],
                'description' => (string) $r['description'],
                'description_ar' => (string) $r['description_ar'],
                'tags' => json_encode(array_values((array) $r['tags']), JSON_UNESCAPED_UNICODE),
                'tags_ar' => json_encode(array_values((array) $r['tags_ar']), JSON_UNESCAPED_UNICODE),
                'button_url' => null,
                'colors' => json_encode(array_values((array) $r['colors'])),
                'image' => 'uploads/brand-banners/'.basename((string) $r['image']),
                'image_w' => (int) $r['image_w'],
                'image_h' => (int) $r['image_h'],
                'small' => (bool) $r['small'],
                'elements' => json_encode($els),
                'active' => $pid !== null,
                'position' => $i + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('brand_banners')->insert($rows);
    }

    public function down(): void {}

    private function ship(): void
    {
        foreach (glob(resource_path('brand-banners/*.webp')) ?: [] as $src) {
            try {
                $file = basename($src);
                $rel = 'uploads/brand-banners/'.$file;
                $dest = rtrim(public_path(), '/').'/'.$rel;
                $dir = dirname($dest);

                if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
                    continue;
                }

                if (! is_file($dest)) {
                    $tmp = $dest.'.'.getmypid().'.part';

                    if (! @copy($src, $tmp) || ! @rename($tmp, $dest)) {
                        @unlink($tmp);

                        continue;
                    }

                    @chmod($dest, 0644);
                }

                if (class_exists(\App\Support\MediaRegistrar::class)) {
                    \App\Support\MediaRegistrar::record($rel, $file, 'image/webp');
                }

                // The small round-button copies (t-*) need no copies of their own.
                if (! str_starts_with($file, 't-') && \App\Support\ImageVariants::available()) {
                    \App\Support\ImageVariants::generate('/'.$rel);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
};
