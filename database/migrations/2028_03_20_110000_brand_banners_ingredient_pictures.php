<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/*
 * Brand banners: each of the five new banners (2.60.733) gets ingredient
 * pictures from its own formula (the owner, 23 Dec 2026: "i need the element
 * different, did u make research on the products? like what ingredients").
 * 2.60.733 had borrowed the pictures of older banners: lilies and lotus beside a
 * snail essence, peony and daisy beside a rice sunscreen.
 *
 *   COSRX Snail 96          gel drops (snail mucin, sodium hyaluronate)
 *   Beauty of Joseon Sun    rice stalks (rice extract, rice germ), a leaf (green tea)
 *   Laneige Lip Mask Berry  strawberry, blueberries, raspberries (Berry Mix Complex)
 *   Dr. Althea 345          drops (hyaluronic acid, panthenol), a leaf (centella)
 *   AXIS-Y Dark Spot Serum  rice stalk (rice bran), a leaf, drops (squalane)
 *
 * The rice stalk is cut from AXIS-Y's own product photo; the strawberry is
 * "Strawberry (transparent background).png" from Wikimedia Commons.
 *
 * A banner is changed only while it still carries exactly the pictures
 * 2.60.733 gave it, so anything the owner has edited is left alone. AXIS-Y's
 * text now names sea buckthorn and rice bran, which the tube and the product
 * page list, beside papaya. Every value is written here.
 */
return new class extends Migration
{
    /** slug => [the pictures 2.60.733 gave it, the new pictures] */
    private function swaps(): array
    {
        return [
            'cosrx-advanced-snail-96-mucin-power-essence-100ml' => [['lily.webp', 'lotus.webp', 'drop-b.webp', 'drop-a.webp'], [['src' => 'uploads/brand-banners/drop-a.webp', 'iw' => 186, 'ih' => 188, 'x' => 61, 'y' => 60, 's' => 17, 'r' => 8, 'd' => 9, 'blur' => 0.0, 'op' => 1.0], ['src' => 'uploads/brand-banners/drop-b.webp', 'iw' => 120, 'ih' => 120, 'x' => 28, 'y' => 10, 's' => 12, 'r' => -12, 'd' => 11, 'blur' => 1.6, 'op' => 0.8], ['src' => 'uploads/brand-banners/drop-a.webp', 'iw' => 186, 'ih' => 188, 'x' => 27, 'y' => 62, 's' => 19, 'r' => -8, 'd' => 12, 'blur' => 0.0, 'op' => 1.0]]],
            'beauty-of-joseon-relief-sun-rice-probiotics-spf50-pa-50ml' => [['peony.webp', 'rose-cream.webp', 'daisy.webp'], [['src' => 'uploads/brand-banners/rice-stalk.webp', 'iw' => 322, 'ih' => 400, 'x' => 58, 'y' => 6, 's' => 20, 'r' => 10, 'd' => 10, 'blur' => 1.6, 'op' => 0.85], ['src' => 'uploads/brand-banners/leaf.webp', 'iw' => 338, 'ih' => 400, 'x' => 29, 'y' => 64, 's' => 18, 'r' => -8, 'd' => 11, 'blur' => 0.0, 'op' => 1.0], ['src' => 'uploads/brand-banners/rice-stalk.webp', 'iw' => 322, 'ih' => 400, 'x' => 61, 'y' => 68, 's' => 18, 'r' => 6, 'd' => 9, 'blur' => 0.0, 'op' => 1.0]]],
            'laneige-lip-sleeping-mask-20g' => [['berry1.webp', 'rasp1.webp', 'rasp1.webp', 'rasp2.webp', 'berry1.webp'], [['src' => 'uploads/brand-banners/berry1.webp', 'iw' => 162, 'ih' => 122, 'x' => 35, 'y' => 72, 's' => 9, 'r' => 0, 'd' => 7, 'blur' => 0.0, 'op' => 1.0], ['src' => 'uploads/brand-banners/rasp1.webp', 'iw' => 134, 'ih' => 122, 'x' => 61, 'y' => 78, 's' => 8, 'r' => -14, 'd' => 9, 'blur' => 0.0, 'op' => 1.0], ['src' => 'uploads/brand-banners/strawberry.webp', 'iw' => 223, 'ih' => 300, 'x' => 63, 'y' => 46, 's' => 7, 'r' => 12, 'd' => 11, 'blur' => 0.0, 'op' => 1.0], ['src' => 'uploads/brand-banners/rasp2.webp', 'iw' => 135, 'ih' => 127, 'x' => 60, 'y' => 12, 's' => 6.5, 'r' => 20, 'd' => 8, 'blur' => 1.2, 'op' => 0.85], ['src' => 'uploads/brand-banners/berry1.webp', 'iw' => 162, 'ih' => 122, 'x' => 37, 'y' => 16, 's' => 6, 'r' => 30, 'd' => 10, 'blur' => 2.0, 'op' => 0.8]]],
            'dr-althea-345-relief-cream' => [['ice.webp', 'ice.webp', 'lily.webp'], [['src' => 'uploads/brand-banners/drop-a.webp', 'iw' => 186, 'ih' => 188, 'x' => 62, 'y' => 58, 's' => 15, 'r' => 8, 'd' => 9, 'blur' => 0.0, 'op' => 1.0], ['src' => 'uploads/brand-banners/drop-b.webp', 'iw' => 120, 'ih' => 120, 'x' => 29, 'y' => 9, 's' => 11, 'r' => -12, 'd' => 11, 'blur' => 1.6, 'op' => 0.8], ['src' => 'uploads/brand-banners/leaf.webp', 'iw' => 338, 'ih' => 400, 'x' => 27, 'y' => 64, 's' => 18, 'r' => -6, 'd' => 12, 'blur' => 0.0, 'op' => 1.0]]],
            'axis-y-dark-spot-correcting-glow-serum' => [['leaf.webp', 'ice.webp', 'lime.webp', 'ice.webp'], [['src' => 'uploads/brand-banners/leaf.webp', 'iw' => 338, 'ih' => 400, 'x' => 58, 'y' => 24, 's' => 22, 'r' => 8, 'd' => 12, 'blur' => 0.0, 'op' => 1.0], ['src' => 'uploads/brand-banners/drop-b.webp', 'iw' => 120, 'ih' => 120, 'x' => 30, 'y' => 66, 's' => 12, 'r' => -10, 'd' => 9, 'blur' => 1.2, 'op' => 0.85], ['src' => 'uploads/brand-banners/rice-stalk.webp', 'iw' => 322, 'ih' => 400, 'x' => 62, 'y' => 70, 's' => 14, 'r' => 10, 'd' => 10, 'blur' => 0.0, 'op' => 1.0], ['src' => 'uploads/brand-banners/drop-a.webp', 'iw' => 186, 'ih' => 188, 'x' => 28, 'y' => 8, 's' => 10, 'r' => 14, 'd' => 11, 'blur' => 2.0, 'op' => 0.75]]],
        ];
    }

    public function up(): void
    {
        $this->ship(['rice-stalk.webp', 'strawberry.webp']);

        if (! Schema::hasTable('brand_banners')) {
            return;
        }

        $ids = DB::table('products')->whereIn('slug', array_keys($this->swaps()))->pluck('id', 'slug')->all();

        foreach ($this->swaps() as $slug => [$old, $new]) {
            if (! isset($ids[$slug])) {
                continue;
            }

            foreach (DB::table('brand_banners')->where('product_id', $ids[$slug])->get(['id', 'elements', 'description']) as $row) {
                $now = array_map(fn ($e) => basename((string) ($e['src'] ?? '')), (array) json_decode((string) $row->elements, true));

                if ($now !== $old) {
                    continue;
                }

                $set = ['elements' => json_encode($new), 'updated_at' => now()];

                if ($slug === 'axis-y-dark-spot-correcting-glow-serum' && $row->description === '5% niacinamide with papaya extract and squalane fades the look of dark spots and evens tone, for a brighter, glowing complexion that stays hydrated all day.') {
                    $set += [
                        'description' => '5% niacinamide with papaya, sea-buckthorn and rice bran extracts fades the look of dark spots and evens tone, while plant squalane keeps skin hydrated and glowing all day.',
                        'description_ar' => '5% نياسيناميد مع خلاصات البابايا ونبق البحر ونخالة الأرز تخفف مظهر البقع الداكنة وتوحّد اللون، بينما يحافظ السكوالان النباتي على ترطيب البشرة وتوهجها طوال اليوم.',
                        'tags' => json_encode(['5% Niacinamide', 'Sea Buckthorn', 'Squalane']),
                        'tags_ar' => json_encode(['5% نياسيناميد', 'نبق البحر', 'سكوالان'], JSON_UNESCAPED_UNICODE),
                    ];
                }

                DB::table('brand_banners')->where('id', $row->id)->update($set);
            }
        }
    }

    public function down(): void {}

    /** @param list<string> $files */
    private function ship(array $files): void
    {
        foreach ($files as $file) {
            try {
                $src = resource_path('brand-banners/'.$file);
                $rel = 'uploads/brand-banners/'.$file;
                $dest = rtrim(public_path(), '/').'/'.$rel;
                $dir = dirname($dest);

                if (! is_file($src) || (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir))) {
                    continue;
                }

                $tmp = $dest.'.'.getmypid().'.part';

                if (! @copy($src, $tmp) || ! @rename($tmp, $dest)) {
                    @unlink($tmp);

                    continue;
                }

                @chmod($dest, 0644);

                if (class_exists(\App\Support\MediaRegistrar::class)) {
                    \App\Support\MediaRegistrar::record($rel, $file, 'image/webp');
                }

                if (\App\Support\ImageVariants::available()) {
                    \App\Support\ImageVariants::generate('/'.$rel);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
};
