<?php

declare(strict_types=1);

use App\Support\CategorySaleBanner;
use App\Support\SuperSaleBanner;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Lane MCB: the Super Sale banner, gifts strip included, on /collections/
 * medicube/ -- ON, because the owner asked for it (7 December: "i need the
 * medicube banner, same like we have on super sale page, along with the gifts
 * strip"). The default that moved: category_sale_banners[<medicube id>] is
 * seeded; every other category has no entry and draws exactly as before.
 *
 * Found by slug `medicube`; nothing is written when there is no such category.
 * NEVER overwrites: a Medicube entry that already exists (he saved one from
 * Edit banner) is left exactly as it is, and every other category's entry is
 * carried over untouched.
 *
 * The coupon line repeats the Super Sale banner's code only when the shop has
 * that coupon (a public page never offers a code the shop has not got --
 * PublicPagesQuoteRealPricesTest); otherwise the line is off until he types one.
 * The picture is the Super Sale banner's own (the shipped one, or his), so the
 * banner is the one on /super-sale/; he can pick a Medicube photo in Edit
 * banner → Picture.
 */
return new class extends Migration
{
    public function up(): void
    {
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
            $map = $row !== null ? json_decode((string) $row->value, true) : [];
            $map = is_array($map) ? $map : [];

            if (array_key_exists((string) $id, $map) || array_key_exists($id, $map)) {
                return;
            }

            $ssb = json_decode((string) DB::table('settings')->where('key', SuperSaleBanner::KEY)->value('value'), true);
            $ssb = SuperSaleBanner::sanitize(is_array($ssb) ? $ssb : [], false)[0];

            $code = (string) $ssb['code'];
            if ($code !== '' && (! Schema::hasTable('coupons')
                || ! DB::table('coupons')->whereRaw('LOWER(code) = ?', [mb_strtolower($code)])->exists())) {
                $code = '';
            }

            $map[$id] = array_merge(SuperSaleBanner::defaults(), [
                'on' => true,
                'template' => 'w3',
                'arch' => true,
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
                'tagline_en' => 'UNWRAP YOUR PINK GLOW WITH',
                'tagline_ar' => 'اكتشفي إشراقتكِ الوردية مع',
                'title_en' => 'MEDICUBE',
                'title_ar' => 'ميديكوب',
                'pay_en' => 'SHOP NOW, PAY LATER',
                'pay_ar' => 'تسوّقي الآن وادفعي لاحقاً',
                'gifts_en' => 'Free gifts with every order',
                'gifts_ar' => 'هدايا مجانية مع كل طلب',
                'num_en' => '',
                'num_ar' => '',
            ]);
            $map[$id] = SuperSaleBanner::sanitize($map[$id], false)[0];
            ksort($map);

            $value = json_encode($map, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            if ($row !== null) {
                DB::table('settings')->where('key', CategorySaleBanner::KEY)->update(['value' => $value, 'autoload' => true, 'updated_at' => now()]);
            } else {
                DB::table('settings')->insert(['key' => CategorySaleBanner::KEY, 'value' => $value, 'autoload' => true, 'created_at' => now(), 'updated_at' => now()]);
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

    public function down(): void {}
};
