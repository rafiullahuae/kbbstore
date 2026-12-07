<?php

declare(strict_types=1);

use App\Support\CategorySaleBanner;
use App\Support\SaleTemplates;
use App\Support\SuperSaleBanner;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Lane MCC: Medicube's banner in Medicube's own look, with the latest Medicube
 * products spread across it instead of the Super Sale's model photo -- ON,
 * because the owner asked for it (7 December: "on medicube, i don't need the
 * girl, i want the latest products from medicube", "follow the Medicube color
 * scheme for the banner", and on the preview: "the products images can come
 * over the banner too ... remove the background box type. just spread the
 * products in beautiful style").
 *
 * 1. Ships the four product pictures (CategorySaleBanner::MEDICUBE_PICTURES)
 *    from resources/banners/ to the web root's uploads/appearance/, records
 *    them in the Media Library and makes their img-cache copies, as
 *    2027_12_26_100000 did for the Super Sale's cutout.
 *
 * 2. DEFAULTS THAT MOVED, on Medicube's entry in category_sale_banners only,
 *    each ONLY where it is still exactly what 2028_03_04_100000 seeded --
 *    anything he changed in Edit banner stays his:
 *      template   'w3' (Blush Frost)                -> 'c1' (Medicube · Signature)
 *      tagline    'UNWRAP YOUR PINK GLOW WITH' / AR -> 'THE LATEST FROM' / 'أحدث إصدارات'
 *      arch       on                                -> off (no box behind the products)
 *      pictures   the Super Sale's (or the shipped) -> the Medicube spreads: phone and
 *                 computer ("Rectangle design", whole picture), English and Arabic,
 *                 all transparent
 *    The pictures move together, and only when the phone picture is still the
 *    Super Sale's; a slot he filled himself is never replaced. Gifts, logos,
 *    coupon, band, sizes and colours are not touched, nor any other category.
 *
 * Idempotent: a second run finds 'c1' and the Medicube pictures, which match
 * nothing it replaces, and writes nothing.
 */
return new class extends Migration
{
    /** What the Medicube seed wrote, field by field: [old => new]. */
    private const MOVE = [
        'template' => ['w3', 'c1'],
        'tagline_en' => ['UNWRAP YOUR PINK GLOW WITH', 'THE LATEST FROM'],
        'tagline_ar' => ['اكتشفي إشراقتكِ الوردية مع', 'أحدث إصدارات'],
        'arch' => [true, false],
    ];

    public function up(): void
    {
        $shipped = $this->ship();

        try {
            if (! Schema::hasTable('settings') || ! Schema::hasTable('categories') || ! SaleTemplates::has('c1')) {
                return;
            }

            $id = DB::table('categories')->where('slug', 'medicube')->value('id');
            if ($id === null) {
                return;
            }
            $id = (int) $id;

            $row = DB::table('settings')->where('key', CategorySaleBanner::KEY)->first();
            $map = $row !== null ? json_decode((string) $row->value, true) : null;
            if (! is_array($map)) {
                return;
            }
            $k = array_key_exists((string) $id, $map) ? (string) $id : (array_key_exists($id, $map) ? $id : null);
            if ($k === null || ! is_array($map[$k])) {
                return;   // no Medicube banner: nothing would show it
            }

            $before = $map[$k];
            $c = $before;

            foreach (self::MOVE as $field => [$old, $new]) {
                if (($c[$field] ?? null) === $old) {
                    $c[$field] = $new;
                }
            }

            if ($shipped) {
                $ssb = json_decode((string) DB::table('settings')->where('key', SuperSaleBanner::KEY)->value('value'), true);
                $ssb = SuperSaleBanner::sanitize(is_array($ssb) ? $ssb : [], false)[0];
                // Still the Super Sale's picture (what the seed copied), or the shipped one.
                $theirs = static fn (string $slot): bool => is_string($c[$slot] ?? '') && (($c[$slot] ?? '') === '' || ($c[$slot] ?? '') === $ssb[$slot]);

                if ($theirs('model')) {
                    $c['alpha'] = is_array($c['alpha'] ?? null) ? $c['alpha'] : [];
                    foreach (CategorySaleBanner::MEDICUBE_PICTURES as $slot => $file) {
                        if ($theirs($slot)) {
                            $c[$slot] = '/uploads/appearance/'.$file;
                            $c['alpha'][$slot] = true;
                        }
                    }
                    // The computer shows the wide spread, whole.
                    if (($c['mode_d'] ?? 'single') === 'single' || ($c['mode_d'] ?? '') === $ssb['mode_d']) {
                        $c['mode_d'] = 'rect';
                    }
                    if (($c['fit_d'] ?? 'cover') === 'cover') {
                        $c['fit_d'] = 'contain';
                    }
                }
            }

            if ($c === $before) {
                return;
            }

            $map[$k] = SuperSaleBanner::sanitize($c, false)[0];
            $value = json_encode($map, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            DB::table('settings')->where('key', CategorySaleBanner::KEY)->update(['value' => $value, 'updated_at' => now()]);

            foreach (['kbb.settings', 'kbb.settings.map'] as $cacheKey) {
                try {
                    Cache::forget($cacheKey);
                } catch (\Throwable) {
                    // A cache that cannot forget expires on its own.
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Copy the pictures into the web root; true when all four are there. */
    private function ship(): bool
    {
        $ok = true;
        foreach (CategorySaleBanner::MEDICUBE_PICTURES as $file) {
            try {
                $rel = 'uploads/appearance/'.$file;
                $dest = rtrim(public_path(), '/').'/'.$rel;
                $dir = dirname($dest);

                if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
                    $ok = false;

                    continue;
                }

                if (! is_file($dest)) {
                    $tmp = $dest.'.'.getmypid().'.part';

                    if (! @copy(resource_path('banners/'.$file), $tmp) || ! @rename($tmp, $dest)) {
                        @unlink($tmp);
                        $ok = false;

                        continue;
                    }

                    @chmod($dest, 0644);
                }

                if (class_exists(\App\Support\MediaRegistrar::class)) {
                    \App\Support\MediaRegistrar::record($rel, $file, 'image/webp');
                }

                // WebP stays WebP and keeps its alpha (ImageVariants::write()).
                if (\App\Support\ImageVariants::available()) {
                    \App\Support\ImageVariants::generate('/'.$rel);
                }
            } catch (\Throwable $e) {
                report($e);
                $ok = false;
            }
        }

        return $ok;
    }

    public function down(): void {}
};
