<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Services\FreeGifts;
use App\Services\PageHeaders;
use App\Services\SettingsService;
use App\Support\CategorySaleBanner;
use App\Support\Locale;
use App\Support\SaleTemplates;
use App\Support\SuperSaleBanner;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\PageBannersRoutes;

/**
 * Medicube's banner in Medicube's own look, with the latest Medicube products
 * instead of the Super Sale's model photo (Lane MCC). The owner, 7 December:
 * "on medicube, i don't need the girl, i want the latest products from
 * medicube" and "follow the Medicube color scheme for the banner".
 *
 * Mutation notes, each a line a case below goes red without:
 *   - 'c1' missing from SuperSaleBanner::TEMPLATES (has() false, never offered) -> case 1
 *   - 'c1' missing from any SaleTemplates map (COLOURS/BG/RULES/SIZES/WORDS)   -> case 1
 *   - the migration's `$theirs('model', ...)` move (the girl stays)             -> case 2
 *   - the migration's `=== $old` guard (overwrites what he typed or picked)     -> case 3
 *   - the migration touching any other category, or the Super Sale row          -> case 4
 */
function mccFlush(): void
{
    Setting::flushMap();
    SettingsService::forgetMemo();
    Cache::forget('kbb.settings');
    app()->forgetInstance(FreeGifts::class);
    app()->forgetInstance(PageHeaders::class);
}

function mccCategory(string $slug, string $name): Category
{
    $c = Category::create(['slug' => $slug, 'name' => $name, 'parent_id' => null]);
    $c->forceFill(['path' => $slug, 'depth' => 0])->save();
    $p = Product::create(['slug' => $slug.'-p-'.Str::random(5), 'name' => $name.' Cream', 'type' => 'simple', 'status' => 'publish',
        'is_visible' => true, 'price' => 9000, 'stock_status' => 'instock']);
    $p->categories()->syncWithoutDetaching([$c->id]);

    return $c->fresh();
}

/** 2.60.693's seed, then this lane's move: what the one package does on the live shop. */
function mccMigrate(bool $seed = true): void
{
    if ($seed) {
        (require database_path('migrations/2028_03_04_100000_medicube_category_sale_banner.php'))->up();
        mccFlush();
    }
    (require database_path('migrations/2028_03_05_100000_medicube_banner_brand_look.php'))->up();
    mccFlush();
}

function mccStored(int $id): array
{
    return CategorySaleBanner::stored(app(SettingsService::class)->all())[$id];
}

beforeEach(function () {
    PageBannersRoutes::wire($this->app);
    DB::table('settings')->whereIn('key', [CategorySaleBanner::KEY, SuperSaleBanner::KEY])->delete();
    Setting::query()->updateOrCreate(['key' => Locale::SETTING_ENABLED], ['value' => '1', 'autoload' => true]);
    \App\Models\Coupon::create(['code' => 'GLOW', 'type' => 'fixed_cart', 'amount' => 1000]);
    mccFlush();
});

it('has c1 in every template map, and the editor offers it', function () {
    /*
     * DEFECT IT GUARDS: a template the picker never offers, or one missing a
     * map and drawing half-styled (or a 500 on an undefined key). MUTATION:
     * drop 'c1' from SuperSaleBanner::TEMPLATES -> has() is false -> red.
     */
    $r = new ReflectionClass(SaleTemplates::class);
    foreach (['TEMPLATES', 'WORDS', 'COLOURS', 'BG', 'RULES'] as $map) {
        expect(array_key_exists('c1', $r->getConstant($map)))->toBeTrue($map);
    }
    expect($r->getConstant('SIZES'))->toHaveKey('c')
        ->and(SuperSaleBanner::TEMPLATES)->toContain('c1')
        ->and(SaleTemplates::has('c1'))->toBeTrue()
        ->and(SaleTemplates::family('c1'))->toBe('c')
        ->and(array_column(SaleTemplates::forEditor(), 'key'))->toContain('c1');

    $spec = SuperSaleBanner::editorContext(app(SettingsService::class)->all(), null)['spec'];
    expect(array_column($spec['templates'], 'key'))->toContain('c1')
        ->and($spec['template_defaults'])->toHaveKey('c1')
        ->and($spec['css_templates'])->toContain('.kbb-ssb.ssb-t-c1 ');

    // Medicube's look: no season art, near-black title, raspberry words; landmine-safe CSS.
    $css = SaleTemplates::css('c1').SaleTemplates::cssForced('c1');
    expect($css)->not->toContain('data:image')->not->toContain('round(')->not->toContain('color-mix(')
        ->toContain('color:var(--ssb-title-cd,#111111)')
        ->toContain('color:var(--ssb-tag-cd,#c8165e)');
    $c = SuperSaleBanner::withTemplate(SuperSaleBanner::defaults(), 'c1');
    expect($c['title_en'])->toBe('MEDICUBE')->and($c['title_ar'])->toBe('ميديكوب')
        ->and($c['tagline_en'])->toBe('THE LATEST FROM')->and($c['tagline_ar'])->toBe('أحدث إصدارات');
});

it('shows the Medicube products on /collections/medicube/, in English and Arabic, and no model photo', function () {
    /*
     * DEFECT IT GUARDS: the girl from the Super Sale banner on the Medicube
     * page ("i don't need the girl"). 2.60.693 seeded the Super Sale's picture,
     * so the page drew kbb-super-sale-model-mobile.webp. MUTATION: drop the
     * migration's model move -> the page shows the Super Sale cutout -> red.
     */
    $cat = mccCategory('medicube', 'Medicube');
    mccMigrate();

    foreach (['/collections/medicube/', '/ar/collections/medicube/'] as $path) {
        $html = $this->get($path)->assertOk()->getContent();
        expect($html)->toContain('<div class="kbb-ssb ssb-t-c1 ssb-arch" dir="'.(str_starts_with($path, '/ar') ? 'rtl' : 'ltr').'" data-ssb>')
            ->and($html)->toContain('uploads/appearance/kbb-medicube-banner.webp')
            ->and($html)->toContain('ssb-shm-none')   // transparent: stands on the arch, never cut into it
            ->and($html)->not->toContain(SuperSaleBanner::MODEL_FILE);
    }
    $html = $this->get('/collections/medicube/')->getContent();
    expect($html)->toContain('THE LATEST FROM')->and($html)->not->toContain('UNWRAP YOUR PINK GLOW');
    // The picture offers its img-cache copies (CLAUDE.md: no bare full-size src).
    expect($html)->toMatch('#<img src="[^"]*/img-cache/400/uploads/appearance/kbb-medicube-banner\.webp" srcset="[^"]*200w, [^"]*400w, [^"]*kbb-medicube-banner\.webp 762w"#');

    $c = mccStored($cat->id);
    expect($c['template'])->toBe('c1')->and($c['model'])->toBe(CategorySaleBanner::MEDICUBE_MODEL)
        ->and($c['alpha'])->toBe(['model' => true])->and($c['gifts_on'])->toBeTrue()->and($c['logos'])->toBeTrue()
        ->and($c['code'])->toBe('GLOW')->and($c['arch'])->toBeTrue();
});

it('never overwrites what he changed, and is idempotent', function () {
    /*
     * DEFECT IT GUARDS: the package putting its wording, look or picture back
     * over his own edits from Edit banner. MUTATION: drop the `=== $old`
     * comparison in MOVE (or the `$theirs` check) -> his words/picture are
     * replaced -> red.
     */
    $cat = mccCategory('medicube', 'Medicube');
    (require database_path('migrations/2028_03_04_100000_medicube_category_sale_banner.php'))->up();
    mccFlush();
    $seeded = mccStored($cat->id);
    $his = array_merge($seeded, ['template' => 'w1', 'tagline_en' => 'HIS LINE', 'title_ar' => 'عنوانه', 'model' => '/uploads/his/photo.webp', 'code' => 'GLOW']);
    app(SettingsService::class)->set(CategorySaleBanner::KEY, [$cat->id => $his]);
    mccFlush();

    mccMigrate(false);
    $c = mccStored($cat->id);
    expect($c['template'])->toBe('w1')->and($c['tagline_en'])->toBe('HIS LINE')->and($c['title_ar'])->toBe('عنوانه')
        ->and($c['model'])->toBe('/uploads/his/photo.webp')
        // what he left alone still moves
        ->and($c['tagline_ar'])->toBe('أحدث إصدارات');

    // Idempotent: run it twice on a fresh seed; the second run writes nothing.
    DB::table('settings')->where('key', CategorySaleBanner::KEY)->delete();
    mccFlush();
    mccMigrate();
    $once = DB::table('settings')->where('key', CategorySaleBanner::KEY)->value('value');
    mccMigrate(false);
    expect(DB::table('settings')->where('key', CategorySaleBanner::KEY)->value('value'))->toBe($once);

    // No Medicube banner at all: nothing is written.
    DB::table('settings')->where('key', CategorySaleBanner::KEY)->delete();
    mccMigrate(false);
    expect(DB::table('settings')->where('key', CategorySaleBanner::KEY)->exists())->toBeFalse();
});

it('leaves /super-sale/ and every other category byte-identical', function () {
    /*
     * DEFECT IT GUARDS: the brand look or the products picture leaking onto
     * the Super Sale banner or another category. MUTATION: write the move to
     * every entry of the map, or to super_sale_banner -> red.
     */
    mccCategory('medicube', 'Medicube');
    $other = mccCategory('skincare-mcc', 'Skincare MCC');
    (require database_path('migrations/2028_03_04_100000_medicube_category_sale_banner.php'))->up();
    $map = json_decode((string) DB::table('settings')->where('key', CategorySaleBanner::KEY)->value('value'), true);
    $map[$other->id] = SuperSaleBanner::withTemplate(SuperSaleBanner::defaults(), 'w3');
    DB::table('settings')->where('key', CategorySaleBanner::KEY)->update(['value' => json_encode($map, JSON_UNESCAPED_UNICODE)]);
    mccFlush();

    $pages = ['/super-sale/', '/ar/super-sale/', '/collections/skincare-mcc/', '/ar/collections/skincare-mcc/'];
    $before = array_map(fn ($p) => $this->get($p)->assertOk()->getContent(), $pages);
    mccMigrate(false);
    $after = array_map(fn ($p) => $this->get($p)->assertOk()->getContent(), $pages);

    expect($after)->toBe($before)
        ->and($after[0])->not->toContain('ssb-t-c1')
        ->and($after[2])->toContain('ssb-t-w3')->not->toContain('kbb-medicube-banner')
        ->and(DB::table('settings')->where('key', SuperSaleBanner::KEY)->exists())->toBeFalse();
});
