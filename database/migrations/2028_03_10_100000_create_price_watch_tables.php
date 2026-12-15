<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Prices Updates (15 Dec 2026). The owner: "we mostly order from those platforms, so if the product is not available
 * etc or high price, then ofcourse we are in loss. this research i want ... with options to make out of stock ... or
 * increase the prices". Six tables, then the first real check (Claude, 15 Dec 2026 08:21 UTC: Chemist Warehouse UAE
 * and Aster, checked by hand-run research) so the first scheduled check has something to compare with.
 *
 *   price_watch_scope         the brands and categories the owner picked (Prices Updates -> Settings -> What to check)
 *   price_watch_links         one product's page on one platform; confirmed = a person (or the seed) matched it
 *   price_watch_checks        one run: who started it, progress (processed/total), heartbeat, counts
 *   price_watch_observations  what one run saw for one product on one platform
 *   price_watch_nonces        the Mac runner's used nonces (a replayed signed request is refused)
 *   price_change_log          every price / stock change made from Prices Updates, with its Undo
 */
return new class extends Migration
{
    /** [slug, platform, found, url, external id, price fils, was fils, in stock] from the 15 Dec research. */
    private const SEED = [
        ['abib-airy-sunstick-smoothing-bar', 'cw', false, null, null, null, null, null],
        ['abib-airy-sunstick-smoothing-bar', 'aster', false, null, null, null, null, null],
        ['abib-collagen-eye-patch-jericho-rose-jelly', 'cw', false, null, null, null, null, null],
        ['abib-collagen-eye-patch-jericho-rose-jelly', 'aster', true, 'https://www.myaster.com/en/online-pharmacy/p/abib-jericho-rose-jelly-collagen-eye-patches-pack-of-60s/1065794', '1065794', 6775, 13550, true],
        ['abib-glutathiosome-dark-spot-pad-vita-touch', 'cw', true, 'https://www.chemistwarehouse.ae/products/abib-glutathiosome-dark-spot-vita-touch-60-pads', 'abib-glutathiosome-dark-spot-vita-touch-60-pads', 5849, 13900, true],
        ['abib-glutathiosome-dark-spot-pad-vita-touch', 'aster', false, null, null, null, null, null],
        ['abib-glutathiosome-dark-spot-serum-vita-drop', 'cw', true, 'https://www.chemistwarehouse.ae/products/abib-glutathiosome-dark-spot-vita-drop-serum-50ml', 'abib-glutathiosome-dark-spot-vita-drop-serum-50ml', 5849, 15900, true],
        ['abib-glutathiosome-dark-spot-serum-vita-drop', 'aster', false, null, null, null, null, null],
        ['abib-heartleaf-essence-calming-pump', 'cw', false, null, null, null, null, null],
        ['abib-heartleaf-essence-calming-pump', 'aster', true, 'https://www.myaster.com/en/online-pharmacy/p/abib-heartleaf-essence-calming-pump-50ml/1065789', '1065789', 7300, 14600, true],
        ['abib-hydration-gel-water-tube', 'cw', false, null, null, null, null, null],
        ['abib-hydration-gel-water-tube', 'aster', false, null, null, null, null, null],
        ['abib-pdrn-collagen-lip-mask-glazed-jelly', 'cw', false, null, null, null, null, null],
        ['abib-pdrn-collagen-lip-mask-glazed-jelly', 'aster', true, 'https://www.myaster.com/en/online-pharmacy/p/abib-pdrn-collagen-lip-mask-glazed-jelly-11g/1069762', '1069762', 4475, 8950, true],
        ['abib-pdrn-retinal-eye-patch-glow-jelly', 'cw', false, null, null, null, null, null],
        ['abib-pdrn-retinal-eye-patch-glow-jelly', 'aster', false, null, null, null, null, null],
        ['abib-pdrn-volume-fill-it-booster-cr-me-2-5-tube', 'cw', false, null, null, null, null, null],
        ['abib-pdrn-volume-fill-it-booster-cr-me-2-5-tube', 'aster', false, null, null, null, null, null],
        ['abib-quick-sunstick-protection-bar', 'cw', false, null, null, null, null, null],
        ['abib-quick-sunstick-protection-bar', 'aster', true, 'https://www.myaster.com/en/online-pharmacy/p/abib-spf50-pa-quick-sunstick-protection-bar-22g/1065788', '1065788', 7300, 14600, true],
        ['abib-retinal-eye-serum-lifting-roller', 'cw', false, null, null, null, null, null],
        ['abib-retinal-eye-serum-lifting-roller', 'aster', false, null, null, null, null, null],
        ['abib-rice-probiotics-overnight-mask-barrier-jelly', 'cw', false, null, null, null, null, null],
        ['abib-rice-probiotics-overnight-mask-barrier-jelly', 'aster', true, 'https://www.myaster.com/en/online-pharmacy/p/abib-barrier-jelly-rice-probiotics-overnight-face-mask-80ml/1065795', '1065795', 6775, 13550, true],
        ['aprilskin-carrotene-clarifying-serum', 'cw', false, null, null, null, null, null],
        ['aprilskin-carrotene-clarifying-serum', 'aster', false, null, null, null, null, null],
        ['aprilskin-carrotene-ipmp-clearing-solution', 'cw', false, null, null, null, null, null],
        ['aprilskin-carrotene-ipmp-clearing-solution', 'aster', false, null, null, null, null, null],
        ['aprilskin-carrotene-ipmp-exfoliating-body-wash', 'cw', false, null, null, null, null, null],
        ['aprilskin-carrotene-ipmp-exfoliating-body-wash', 'aster', false, null, null, null, null, null],
        ['aprilskin-carrotene-ipmp-hydramelt-cleansing-balm', 'cw', false, null, null, null, null, null],
        ['aprilskin-carrotene-ipmp-hydramelt-cleansing-balm', 'aster', false, null, null, null, null, null],
        ['aprilskin-carrotene-pore-clay-mask', 'cw', false, null, null, null, null, null],
        ['aprilskin-carrotene-pore-clay-mask', 'aster', false, null, null, null, null, null],
        ['aprilskin-pink-aloe-mucin-serum', 'cw', false, null, null, null, null, null],
        ['aprilskin-pink-aloe-mucin-serum', 'aster', false, null, null, null, null, null],
        ['aprilskin-pink-aloe-pack-cleanser', 'cw', false, null, null, null, null, null],
        ['aprilskin-pink-aloe-pack-cleanser', 'aster', false, null, null, null, null, null],
        ['aprilskin-pink-aloe-vita-toner', 'cw', false, null, null, null, null, null],
        ['aprilskin-pink-aloe-vita-toner', 'aster', false, null, null, null, null, null],
        ['aprilskin-real-calendula-peel-off-pack', 'cw', false, null, null, null, null, null],
        ['aprilskin-real-calendula-peel-off-pack', 'aster', false, null, null, null, null, null],
        ['aprilskin-real-carrotene-acne-foam-cleanser', 'cw', false, null, null, null, null, null],
        ['aprilskin-real-carrotene-acne-foam-cleanser', 'aster', false, null, null, null, null, null],
        ['aprilskin-txa-niacinamide-99-deep-cleanser', 'cw', false, null, null, null, null, null],
        ['aprilskin-txa-niacinamide-99-deep-cleanser', 'aster', false, null, null, null, null, null],
        ['aprilskin-txa-niacinamide-99-milky-toner', 'cw', false, null, null, null, null, null],
        ['aprilskin-txa-niacinamide-99-milky-toner', 'aster', false, null, null, null, null, null],
        ['aprilskin-txa-niacinamide-99-night-wrapping-mask', 'cw', false, null, null, null, null, null],
        ['aprilskin-txa-niacinamide-99-night-wrapping-mask', 'aster', false, null, null, null, null, null],
        ['aprilskin-txa-niacinamide-collagen-99-capsule-gel-mask-set', 'cw', false, null, null, null, null, null],
        ['aprilskin-txa-niacinamide-collagen-99-capsule-gel-mask-set', 'aster', false, null, null, null, null, null],
        ['aprilskin-txa-niacinamide-toning-shot-99-serum', 'cw', false, null, null, null, null, null],
        ['aprilskin-txa-niacinamide-toning-shot-99-serum', 'aster', false, null, null, null, null, null],
        ['aromatica-rosemary-dry-shampoo-powder', 'cw', false, null, null, null, null, null],
        ['aromatica-rosemary-dry-shampoo-powder', 'aster', false, null, null, null, null, null],
        ['aromatica-rosemary-hair-thickening-conditioner-mini', 'cw', false, null, null, null, null, null],
        ['aromatica-rosemary-hair-thickening-conditioner-mini', 'aster', false, null, null, null, null, null],
        ['aromatica-rosemary-root-enhancer-100ml', 'cw', false, null, null, null, null, null],
        ['aromatica-rosemary-root-enhancer-100ml', 'aster', true, 'https://www.myaster.com/en/online-pharmacy/p/aromatica-rosemary-leave-in-root-enhancing-scalp-spray-with-salicylic-acid-100ml/1057614', '1057614', 5200, 10400, true],
        ['aromatica-rosemary-scalp-scaling-shampoo', 'cw', false, null, null, null, null, null],
        ['aromatica-rosemary-scalp-scaling-shampoo', 'aster', true, 'https://www.myaster.com/en/online-pharmacy/p/aromatica-rosemary-scalp-scaling-shampoo-180ml/1066824', '1066824', 5000, 10000, true],
        ['aromatica-rosemary-scalp-scaling-shampoo-400ml', 'cw', false, null, null, null, null, null],
        ['aromatica-rosemary-scalp-scaling-shampoo-400ml', 'aster', false, null, null, null, null, null],
        ['aromatica-rosemary-scalp-scrub', 'cw', false, null, null, null, null, null],
        ['aromatica-rosemary-scalp-scrub', 'aster', true, 'https://www.myaster.com/en/online-pharmacy/p/aromatica-rosemary-natural-exfoliating-scalp-scrub-with-bha-165g/1057613', '1057613', 4675, 9350, true],
        ['aromatica-tea-tree-purifying-shampoo', 'cw', false, null, null, null, null, null],
        ['aromatica-tea-tree-purifying-shampoo', 'aster', false, null, null, null, null, null],
        ['sebum-sweeper-pore-cleansing-silicone-brush', 'cw', false, null, null, null, null, null],
        ['sebum-sweeper-pore-cleansing-silicone-brush', 'aster', false, null, null, null, null, null],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('price_watch_scope')) {
            Schema::create('price_watch_scope', function (Blueprint $t) {
                $t->id();
                $t->string('kind', 16);               // brand | category
                $t->unsignedBigInteger('ref_id');
                $t->timestamps();
                $t->unique(['kind', 'ref_id']);
            });
        }

        if (! Schema::hasTable('price_watch_links')) {
            Schema::create('price_watch_links', function (Blueprint $t) {
                $t->id();
                $t->foreignId('product_id')->constrained()->cascadeOnDelete();
                $t->string('platform', 16);
                $t->string('url', 500);
                $t->string('external_id', 191)->nullable();
                $t->boolean('confirmed')->default(false);
                $t->timestamps();
                $t->unique(['product_id', 'platform']);
            });
        }

        if (! Schema::hasTable('price_watch_checks')) {
            Schema::create('price_watch_checks', function (Blueprint $t) {
                $t->id();
                $t->string('trigger', 16);            // scheduled | manual | added | runner | seed
                $t->string('status', 16)->index();   // queued | running | done | failed
                $t->json('product_ids')->nullable(); // a run limited to these products (newly added scope)
                $t->unsignedInteger('total')->default(0);
                $t->unsignedInteger('processed')->default(0);
                $t->string('current_platform', 16)->nullable();
                $t->unsignedInteger('found')->default(0);
                $t->unsignedInteger('changes')->default(0);
                $t->string('error', 255)->nullable();
                $t->unsignedBigInteger('started_by')->nullable();
                $t->timestamp('started_at')->nullable();
                $t->timestamp('heartbeat_at')->nullable();
                $t->timestamp('finished_at')->nullable();
                $t->timestamp('mailed_at')->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('price_watch_observations')) {
            Schema::create('price_watch_observations', function (Blueprint $t) {
                $t->id();
                $t->foreignId('check_id')->constrained('price_watch_checks')->cascadeOnDelete();
                $t->foreignId('product_id')->constrained()->cascadeOnDelete();
                $t->string('platform', 16);
                $t->boolean('found')->default(false);
                $t->boolean('in_stock')->nullable();
                $t->integer('price_fils')->nullable();
                $t->integer('was_fils')->nullable();
                $t->string('seller', 120)->nullable();
                $t->boolean('eligible')->default(false);
                $t->string('url', 500)->nullable();
                $t->string('error', 191)->nullable();
                $t->timestamp('observed_at')->nullable();
                $t->unique(['check_id', 'product_id', 'platform']);
                $t->index(['product_id', 'platform', 'check_id']);
            });
        }

        if (! Schema::hasTable('price_watch_nonces')) {
            Schema::create('price_watch_nonces', function (Blueprint $t) {
                $t->string('nonce', 64)->primary();
                $t->timestamp('expires_at')->index();
            });
        }

        if (! Schema::hasTable('price_change_log')) {
            Schema::create('price_change_log', function (Blueprint $t) {
                $t->id();
                $t->string('batch', 36)->index();
                $t->unsignedBigInteger('admin_user_id')->nullable();
                $t->unsignedBigInteger('product_id')->index();
                $t->json('before');
                $t->json('after');
                $t->string('source', 16)->default('admin');   // admin | owner-app
                $t->string('summary', 191)->nullable();
                $t->timestamp('undone_at')->nullable();
                $t->timestamp('created_at')->nullable();
            });
        }

        $this->seed();
    }

    private function seed(): void
    {
        if (DB::table('price_watch_scope')->exists() || DB::table('price_watch_checks')->exists()) {
            return;   // already seeded, or the owner has been using it
        }

        $now = now();
        foreach (DB::table('brands')->get(['id', 'name', 'slug']) as $b) {
            $n = strtolower(preg_replace('/[^a-z]/i', '', (string) $b->name));
            if (in_array($n, ['abib', 'aprilskin', 'aromatica'], true)) {
                DB::table('price_watch_scope')->insertOrIgnore(['kind' => 'brand', 'ref_id' => $b->id, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        $ids = DB::table('products')->whereIn('slug', array_unique(array_column(self::SEED, 0)))->pluck('id', 'slug');
        if ($ids->isEmpty()) {
            return;
        }

        $at = '2026-12-15 08:21:00';
        $check = DB::table('price_watch_checks')->insertGetId([
            'trigger' => 'seed', 'status' => 'done', 'total' => $ids->count(), 'processed' => $ids->count(),
            'found' => 0, 'started_at' => '2026-12-15 08:18:00', 'heartbeat_at' => $at, 'finished_at' => $at,
            'mailed_at' => $at, 'created_at' => $at, 'updated_at' => $at,
        ]);

        $found = 0;
        foreach (self::SEED as [$slug, $platform, $isFound, $url, $ext, $price, $was, $stock]) {
            $pid = $ids[$slug] ?? null;
            if ($pid === null) {
                continue;
            }
            if ($isFound) {
                $found++;
                DB::table('price_watch_links')->insertOrIgnore(['product_id' => $pid, 'platform' => $platform, 'url' => $url,
                    'external_id' => $ext, 'confirmed' => true, 'created_at' => $at, 'updated_at' => $at]);
            }
            DB::table('price_watch_observations')->insertOrIgnore([
                'check_id' => $check, 'product_id' => $pid, 'platform' => $platform, 'found' => $isFound,
                'in_stock' => $stock, 'price_fils' => $price, 'was_fils' => $was, 'eligible' => $isFound,
                'seller' => $isFound ? ($platform === 'cw' ? 'Chemist Warehouse' : 'Aster') : null,
                'url' => $url, 'observed_at' => $at,
            ]);
        }
        DB::table('price_watch_checks')->where('id', $check)->update(['found' => $found]);
    }

    public function down(): void
    {
        foreach (['price_change_log', 'price_watch_nonces', 'price_watch_observations', 'price_watch_checks', 'price_watch_links', 'price_watch_scope'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
