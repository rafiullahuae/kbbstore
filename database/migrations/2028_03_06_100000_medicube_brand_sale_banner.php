<?php

declare(strict_types=1);

use App\Support\BrandSaleBanner;
use App\Support\CategorySaleBanner;
use App\Support\SaleTemplates;
use App\Support\SuperSaleBanner;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Lane MBB: the Medicube sale banner, gifts strip included, on /brands/
 * medicube/ -- ON, because the owner asked for it (7 December: "i need the
 * same banner on https://kbeautybliss.com/brands/medicube/ medicube brand
 * too"). The default that moved: brand_sale_banners[<medicube brand id>] is
 * seeded; every other brand has no entry and draws exactly as before.
 *
 * "The same banner" is the Medicube CATEGORY's, exactly as it is stored now
 * (2028_03_04_100000 seeded it, 2028_03_05_100000 gave it the c1 "Medicube ·
 * Signature" look and the product spreads, and anything he has since changed
 * in Edit banner is his). Copied as stored. Only when there is no category
 * entry is the same c1 config built here from those two migrations' values.
 *
 * Found by brand slug `medicube`; nothing is written when there is no such
 * brand. NEVER overwrites: a brand entry that already exists is left as it is,
 * and every other brand's entry is carried over untouched. Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        try {
            if (! Schema::hasTable('settings') || ! Schema::hasTable('brands')) {
                return;
            }

            $id = DB::table('brands')->where('slug', 'medicube')->value('id');
            if ($id === null) {
                return;
            }
            $id = (int) $id;

            $row = DB::table('settings')->where('key', BrandSaleBanner::KEY)->first();
            $map = $row !== null ? json_decode((string) $row->value, true) : [];
            $map = is_array($map) ? $map : [];

            if (array_key_exists((string) $id, $map) || array_key_exists($id, $map)) {
                return;
            }

            $map[$id] = SuperSaleBanner::sanitize($this->categorys() ?? $this->built(), false)[0];
            ksort($map);

            $value = json_encode($map, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            if ($row !== null) {
                DB::table('settings')->where('key', BrandSaleBanner::KEY)->update(['value' => $value, 'autoload' => true, 'updated_at' => now()]);
            } else {
                DB::table('settings')->insert(['key' => BrandSaleBanner::KEY, 'value' => $value, 'autoload' => true, 'created_at' => now(), 'updated_at' => now()]);
            }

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

    /** The Medicube category's stored config, as stored, or null. */
    private function categorys(): ?array
    {
        if (! Schema::hasTable('categories')) {
            return null;
        }
        $cat = DB::table('categories')->where('slug', 'medicube')->value('id');
        if ($cat === null) {
            return null;
        }
        $map = json_decode((string) DB::table('settings')->where('key', CategorySaleBanner::KEY)->value('value'), true);
        $c = is_array($map) ? ($map[(string) $cat] ?? $map[(int) $cat] ?? null) : null;

        return is_array($c) ? $c : null;
    }

    /** The same c1 config the two category migrations build, from scratch. */
    private function built(): array
    {
        $ssb = json_decode((string) DB::table('settings')->where('key', SuperSaleBanner::KEY)->value('value'), true);
        $ssb = SuperSaleBanner::sanitize(is_array($ssb) ? $ssb : [], false)[0];

        $code = (string) $ssb['code'];
        if ($code !== '' && (! Schema::hasTable('coupons')
            || ! DB::table('coupons')->whereRaw('LOWER(code) = ?', [mb_strtolower($code)])->exists())) {
            $code = '';
        }

        $c = array_merge(SuperSaleBanner::defaults(), [
            'on' => true,
            'template' => SaleTemplates::has('c1') ? 'c1' : 'w3',
            'arch' => false,
            'logos' => true,
            'gifts_on' => true,
            'band' => $ssb['band'],
            'code' => $code,
            'model_on' => true,
            'model' => $ssb['model'],
            'model_ar' => $ssb['model_ar'],
            'model_d' => $ssb['model_d'],
            'model_d_ar' => $ssb['model_d_ar'],
            'alpha' => $ssb['alpha'],
            'mode_d' => $ssb['mode_d'],
            'tagline_en' => 'THE LATEST FROM',
            'tagline_ar' => 'أحدث إصدارات',
            'title_en' => 'MEDICUBE',
            'title_ar' => 'ميديكوب',
            'pay_en' => 'SHOP NOW, PAY LATER',
            'pay_ar' => 'تسوّقي الآن وادفعي لاحقاً',
            'gifts_en' => 'Free gifts with every order',
            'gifts_ar' => 'هدايا مجانية مع كل طلب',
            'num_en' => '',
            'num_ar' => '',
        ]);

        // The Medicube product spreads, when 2028_03_05_100000 shipped them.
        $shipped = true;
        foreach (CategorySaleBanner::MEDICUBE_PICTURES as $file) {
            $shipped = $shipped && is_file(rtrim(public_path(), '/').'/uploads/appearance/'.$file);
        }
        if ($shipped) {
            $c['alpha'] = is_array($c['alpha'] ?? null) ? $c['alpha'] : [];
            foreach (CategorySaleBanner::MEDICUBE_PICTURES as $slot => $file) {
                $c[$slot] = '/uploads/appearance/'.$file;
                $c['alpha'][$slot] = true;
            }
            $c['mode_d'] = 'rect';
            $c['fit_d'] = 'contain';
        }

        return $c;
    }

    public function down(): void {}
};
