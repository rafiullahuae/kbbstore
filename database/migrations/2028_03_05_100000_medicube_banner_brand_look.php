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
 * products instead of the Super Sale's model photo -- ON, because the owner
 * asked for it (7 December: "on medicube, i don't need the girl, i want the
 * latest products from medicube" and "follow the Medicube color scheme for the
 * banner").
 *
 * 1. Ships the three product pictures (resources/banners/kbb-medicube-banner
 *    {,-b,-c}.webp) to the web root's uploads/appearance/, records them in
 *    the Media Library and makes their img-cache copies, as 2027_12_26_100000
 *    did for the Super Sale's cutout.
 *
 * 2. DEFAULTS THAT MOVED, on Medicube's entry in category_sale_banners only,
 *    and each one ONLY where it is still exactly what 2.60.693 seeded
 *    (2028_03_04_100000) -- anything he changed in Edit banner stays his:
 *      template   'w3' (Blush Frost)                 -> 'c1' (Medicube · Signature)
 *      tagline    'UNWRAP YOUR PINK GLOW WITH' / AR  -> 'THE LATEST FROM' / 'أحدث إصدارات'
 *      title      'MEDICUBE' / 'ميديكوب'              -> the same (c1's own words)
 *      picture    the Super Sale's (or the shipped)  -> the Medicube products, transparent
 *    The Super Sale's Arabic and computer pictures copied by 2.60.693 are
 *    cleared only where they are still the Super Sale's, so Arabic and the
 *    computer show the products too. Gifts, logos, coupon, arch, band, sizes
 *    and colours he set are not touched. Every other category is not touched.
 *
 * Idempotent: a second run finds 'c1' and the Medicube picture, which match
 * nothing it replaces, and writes nothing.
 */
return new class extends Migration
{
    /** What 2.60.693 seeded, field by field: [old => new]. */
    private const MOVE = [
        'template' => ['w3', 'c1'],
        'tagline_en' => ['UNWRAP YOUR PINK GLOW WITH', 'THE LATEST FROM'],
        'tagline_ar' => ['اكتشفي إشراقتكِ الوردية مع', 'أحدث إصدارات'],
        'title_en' => ['MEDICUBE', 'MEDICUBE'],
        'title_ar' => ['ميديكوب', 'ميديكوب'],
    ];

    public function up(): void
    {
        $shipped = $this->ship();

        try {
            if (! Schema::hasTable('settings') || ! Schema::hasTable('categories')) {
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
                return;   // no Medicube banner: nothing he has would show it
            }

            $before = $map[$k];
            $c = $before;

            foreach (self::MOVE as $field => [$old, $new]) {
                if (($c[$field] ?? null) === $old && SaleTemplates::has(self::MOVE['template'][1])) {
                    $c[$field] = $new;
                }
            }

            if ($shipped) {
                $ssb = json_decode((string) DB::table('settings')->where('key', SuperSaleBanner::KEY)->value('value'), true);
                $ssb = SuperSaleBanner::sanitize(is_array($ssb) ? $ssb : [], false)[0];
                $theirs = static fn (string $slot, mixed $v): bool => is_string($v) && ($v === '' || $v === $ssb[$slot]);

                // The phone's picture (and the computer's in "Single image"): the girl -> the products.
                if ($theirs('model', $c['model'] ?? '')) {
                    $c['model'] = CategorySaleBanner::MEDICUBE_MODEL;
                    $c['alpha'] = (is_array($c['alpha'] ?? null) ? $c['alpha'] : []);
                    $c['alpha']['model'] = true;

                    // Arabic and the computer's rectangle inherit it, where they are still the Super Sale's.
                    foreach (['model_ar', 'model_d', 'model_d_ar'] as $slot) {
                        if (($c[$slot] ?? '') !== '' && $theirs($slot, $c[$slot])) {
                            $c[$slot] = '';
                            unset($c['alpha'][$slot]);
                        }
                    }
                    if (($c['mode_d'] ?? 'single') === 'rect' && ($c['model_d'] ?? '') === '' && ($c['model_d_ar'] ?? '') === '') {
                        $c['mode_d'] = 'single';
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

    /** Copy the pictures into the web root; true when the banner's own is there. */
    private function ship(): bool
    {
        foreach (CategorySaleBanner::MEDICUBE_FILES as $file) {
            try {
                $rel = 'uploads/appearance/'.$file;
                $dest = rtrim(public_path(), '/').'/'.$rel;
                $dir = dirname($dest);

                if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
                    continue;
                }

                if (! is_file($dest)) {
                    $tmp = $dest.'.'.getmypid().'.part';

                    if (! @copy(resource_path('banners/'.$file), $tmp) || ! @rename($tmp, $dest)) {
                        @unlink($tmp);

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
            }
        }

        return is_file(public_path(ltrim(CategorySaleBanner::MEDICUBE_MODEL, '/')));
    }

    public function down(): void {}
};
