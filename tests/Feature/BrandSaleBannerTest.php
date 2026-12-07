<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Services\FreeGifts;
use App\Services\PageHeaders;
use App\Services\SettingsService;
use App\Support\BrandSaleBanner;
use App\Support\CategorySaleBanner;
use App\Support\Locale;
use App\Support\SuperSaleBanner;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\PageBannersRoutes;

/**
 * The Medicube sale banner on the Medicube BRAND page (Lane MBB).
 *
 * The owner, 7 December: "i need the same banner on
 * https://kbeautybliss.com/brands/medicube/ medicube brand too." -- the banner
 * he approved for /collections/medicube/ (c1 "Medicube · Signature", the
 * product spreads, the gifts strip). One config per brand in
 * `brand_sale_banners`, drawn by SuperSaleBanner's own view and partial.
 *
 * Mutation notes, each a line a case below goes red without:
 *   - BrandController's `$saleBanner = ... BrandSaleBanner::view(...)`        -> case 1
 *   - brands.blade.php's `@if ($saleBanner ?? null)` block                     -> case 1
 *   - BrandSaleBanner::view() ignoring the id (every brand draws it)           -> case 3
 *   - BrandSaleBanner reading `category_sale_banners` instead of its own row   -> case 2 (draws the category's), 5
 *   - PageBannersApiController's `?brand=` branch (saves to super_sale)        -> case 5
 *   - the migration's array_key_exists() guard (overwrites his banner)         -> case 7
 *   - the migration copying anything but the category's stored entry           -> case 6
 */
function mbbAdmin(string $role = 'owner'): AdminUser
{
    return AdminUser::create(['name' => 'MBB '.$role, 'email' => 'mbb-'.$role.'-'.uniqid().'@example.test', 'password' => 'secret-secret', 'role' => $role]);
}

function mbbFlush(): void
{
    Setting::flushMap();
    SettingsService::forgetMemo();
    Cache::forget('kbb.settings');
    app()->forgetInstance(FreeGifts::class);
    app()->forgetInstance(PageHeaders::class);
}

function mbbBrand(string $slug, string $name, int $products = 1): Brand
{
    $b = Brand::query()->firstOrCreate(['slug' => $slug], ['name' => $name]);
    $b->forceFill(['name' => $name])->save();
    for ($i = 1; $i <= $products; $i++) {
        Product::create(['slug' => $slug.'-p-'.$i.'-'.Str::random(4), 'name' => $name.' Cream '.$i, 'type' => 'simple', 'status' => 'publish',
            'is_visible' => true, 'price' => 9000 + $i, 'stock_status' => 'instock', 'brand_id' => $b->id]);
    }

    return $b->fresh();
}

function mbbCategory(string $slug, string $name): Category
{
    $c = Category::create(['slug' => $slug, 'name' => $name, 'parent_id' => null]);
    $c->forceFill(['path' => $slug, 'depth' => 0])->save();

    return $c->fresh();
}

function mbbGifts(): void
{
    $gift = Product::create([
        'slug' => 'mbb-gift-'.Str::random(5), 'name' => 'Pink Mask', 'status' => 'publish', 'is_visible' => false, 'gift_only' => true,
        'type' => 'simple', 'price' => 2500, 'stock_status' => 'instock', 'manage_stock' => true, 'stock' => 50,
        'image' => '/uploads/mbbt/pink-mask.webp',
    ]);
    $id = DB::table('free_gift_ranges')->insertGetId([
        'min_fils' => 0, 'max_fils' => null, 'label_en' => 'All', 'label_ar' => 'الكل',
        'sort' => 0, 'enabled' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('free_gift_range_items')->insert(['range_id' => $id, 'product_id' => $gift->id, 'quantity' => 1, 'kind' => 'mask', 'role' => 'primary', 'sort' => 0]);
    app(SettingsService::class)->set(FreeGifts::KEY, ['mode' => 'live']);
    mbbFlush();
    app(FreeGifts::class)->compile();
    mbbFlush();
}

/** The category's two migrations, then this lane's. */
function mbbMigrate(bool $category = true): void
{
    if ($category) {
        (require database_path('migrations/2028_03_04_100000_medicube_category_sale_banner.php'))->up();
        mbbFlush();
        (require database_path('migrations/2028_03_05_100000_medicube_banner_brand_look.php'))->up();
        mbbFlush();
    }
    (require database_path('migrations/2028_03_06_100000_medicube_brand_sale_banner.php'))->up();
    mbbFlush();
}

function mbbBlock(string $html): string
{
    return preg_match('#<div class="kbb-ssb[ "].*?</div></div>\n</div>#s', $html, $m) ? $m[0] : '';
}

beforeEach(function () {
    PageBannersRoutes::wire($this->app);
    DB::table('free_gift_ranges')->delete();
    DB::table('settings')->whereIn('key', [BrandSaleBanner::KEY, CategorySaleBanner::KEY, SuperSaleBanner::KEY])->delete();
    Setting::query()->updateOrCreate(['key' => Locale::SETTING_ENABLED], ['value' => '1', 'autoload' => true]);
    \App\Models\Coupon::create(['code' => 'GLOW', 'type' => 'fixed_cart', 'amount' => 1000]);
    mbbFlush();
});

it('draws the Medicube banner and its gifts strip on /brands/medicube/, English and Arabic, in the brand header\'s place', function () {
    /*
     * DEFECT IT GUARDS: the owner asked for "the same banner" on the brand
     * page; it was only ever drawn on /collections/medicube/ and the brand
     * page showed its brand panel. MUTATION: drop `$saleBanner = ...` in
     * BrandController::show() or the view's @if block -> red (no .kbb-ssb).
     */
    mbbCategory('medicube', 'Medicube');
    mbbBrand('medicube', 'Medicube');
    mbbGifts();
    mbbMigrate();

    $en = $this->get('/brands/medicube/')->assertOk()->getContent();
    $block = mbbBlock($en);

    expect($block)->toContain('MEDICUBE')
        ->and($block)->toContain('THE LATEST FROM')
        ->and($block)->toContain('ssb-t-c1')
        ->and($block)->toContain('class="ssb-gifts"')
        ->and($block)->toContain('/pink-mask.webp')
        ->and($en)->toContain('<h1 class="kbb-csb-h">Medicube</h1>')
        ->and(substr_count($en, '<h1'))->toBe(1)               // one heading, the brand's
        ->and(substr_count($en, 'class="kbb-ssb'))->toBe(1)
        ->and($en)->not->toContain('class="brw-hero')          // the brand header is replaced
        ->and($en)->not->toContain('kbb-brand-header')
        ->and(strpos($en, 'class="brw-crumb"'))->toBeLessThan(strpos($en, 'class="kbb-ssb'));

    $ar = mbbBlock($this->get('/ar/brands/medicube/')->assertOk()->getContent());
    expect($ar)->toContain('dir="rtl"')
        ->and($ar)->toContain('ميديكوب')
        ->and($ar)->toContain('أحدث إصدارات')
        ->and($ar)->toContain('class="ssb-gifts"');
});

it('is the category\'s banner, byte for byte', function () {
    /*
     * DEFECT IT GUARDS: "the same banner" drifting -- a brand seeded with a
     * different template, words or pictures than the one he approved on the
     * category. MUTATION: seed the brand from SuperSaleBanner::defaults() or
     * the 03_04 values -> red.
     */
    mbbCategory('medicube', 'Medicube');
    mbbBrand('medicube', 'Medicube');
    mbbGifts();
    mbbMigrate();

    $cat = mbbBlock($this->get('/collections/medicube/')->assertOk()->getContent());
    $brand = mbbBlock($this->get('/brands/medicube/')->assertOk()->getContent());
    expect($cat)->not->toBe('')->and($brand)->toBe($cat);
});

it('leaves every other brand page, /collections/medicube/ and /super-sale/ byte-identical', function () {
    /*
     * DEFECT IT GUARDS: the banner leaking onto every brand once one has it,
     * or the brand seed writing into the category's or the Super Sale row.
     * MUTATION: BrandSaleBanner::view() ignoring the id -> red.
     */
    mbbCategory('medicube', 'Medicube');
    mbbBrand('medicube', 'Medicube');
    mbbBrand('anua-mbb', 'Anua MBB');
    mbbGifts();
    mbbMigrate();
    DB::table('settings')->where('key', BrandSaleBanner::KEY)->delete();
    mbbFlush();

    $pages = ['/brands/anua-mbb/', '/ar/brands/anua-mbb/', '/collections/medicube/', '/super-sale/'];
    $before = array_map(fn ($p) => $this->get($p)->assertOk()->getContent(), $pages);
    mbbMigrate(false);
    $after = array_map(fn ($p) => $this->get($p)->assertOk()->getContent(), $pages);

    expect($after)->toBe($before)
        ->and($after[0])->not->toContain('kbb-csb')
        ->and($this->get('/brands/medicube/')->getContent())->toContain('kbb-csb-h');
});

it('costs at most the gift query on the brand page, and stays flat from 3 products to 40', function () {
    /*
     * DEFECT IT GUARDS: speed is frozen. The config rides on the settings map
     * the request already holds; the gift row is FreeGifts' one query, as on
     * the category. MUTATION: read the row with Setting::query() in
     * BrandSaleBanner::view() -> red.
     */
    $brand = mbbBrand('medicube', 'Medicube', 3);
    mbbGifts();

    $count = function (): int {
        mbbFlush();
        $this->get('/brands/medicube/')->assertOk();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/brands/medicube/')->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };

    $before = $count();
    app(SettingsService::class)->set(BrandSaleBanner::KEY, [$brand->id => ['gifts_on' => false] + SuperSaleBanner::defaults()]);
    $noGifts = $count();
    app(SettingsService::class)->set(BrandSaleBanner::KEY, [$brand->id => SuperSaleBanner::defaults()]);
    $small = $count();

    for ($i = 1; $i <= 37; $i++) {
        Product::create(['slug' => 'mbb-more-'.$i, 'name' => 'MBB More '.$i, 'brand_id' => $brand->id,
            'price' => 2000 + $i, 'status' => 'publish', 'is_visible' => 1, 'stock_status' => 'instock', 'type' => 'simple']);
    }
    $big = $count();

    expect($noGifts)->toBeLessThanOrEqual($before)
        ->and($small)->toBeLessThanOrEqual($before + 1)
        ->and($big)->toBe($small);
});

it('saves a brand\'s banner from Edit banner, to that brand only, validated, under pagebanners.manage', function () {
    /*
     * DEFECT IT GUARDS: the on-page editor on /brands/medicube/ saving into
     * /super-sale/'s banner or the category's (the endpoint is shared), or
     * for a role without the capability. MUTATION: drop the `?brand=` branch
     * in PageBannersApiController::save() -> red (the title lands on
     * /super-sale/).
     */
    $cat = mbbCategory('medicube', 'Medicube');
    $brand = mbbBrand('medicube', 'Medicube');
    mbbMigrate();
    $this->actingAs(mbbAdmin(), 'admin');

    $ctx = $this->getJson('/admin-api/storefront/context?path=/brands/medicube/')->assertOk()->json('salebanner');
    expect($ctx['endpoints']['save'])->toEndWith('/admin-api/page-banners?brand='.$brand->id)
        ->and($ctx['target'])->toMatchArray(['kind' => 'brand', 'id' => $brand->id])
        ->and($ctx['config']['title_en'])->toBe('MEDICUBE')
        ->and($ctx['draft_key'])->toBe('kbb_ssb_draft_b'.$brand->id)
        ->and($ctx['anchor'])->toBe('.brw > nav.brw-crumb');

    $cfg = ['title_en' => 'PINK DAYS'] + $ctx['config'];
    $res = $this->postJson('/admin-api/page-banners?brand='.$brand->id, ['super_sale_banner' => $cfg])->assertOk();
    expect($res->json('sale_banner.config.title_en'))->toBe('PINK DAYS');
    mbbFlush();
    expect(mbbBlock($this->get('/brands/medicube/')->getContent()))->toContain('PINK DAYS')
        ->and(mbbBlock($this->get('/collections/medicube/')->getContent()))->not->toContain('PINK DAYS')
        ->and(mbbBlock($this->get('/super-sale/')->getContent()))->not->toContain('PINK DAYS')
        ->and(CategorySaleBanner::config(app(SettingsService::class)->all(), $cat->id)['title_en'])->toBe('MEDICUBE');

    // Validated: a select stores one of its own options; a picture must be http(s) or root-relative.
    $this->postJson('/admin-api/page-banners?brand='.$brand->id, ['super_sale_banner' => ['template' => 'evil'] + $cfg])->assertStatus(422);
    $this->postJson('/admin-api/page-banners?brand='.$brand->id, ['super_sale_banner' => ['model' => 'javascript:alert(1)'] + $cfg])->assertStatus(422);
    // No such brand, a malformed id: refused, nothing written.
    $this->postJson('/admin-api/page-banners?brand=999999', ['super_sale_banner' => $cfg])->assertStatus(422);
    $this->postJson('/admin-api/page-banners?brand=1x', ['super_sale_banner' => $cfg])->assertStatus(422);
    mbbFlush();
    expect(array_keys(BrandSaleBanner::stored(app(SettingsService::class)->all())))->toBe([$brand->id]);

    // Fails closed: a role without pagebanners.manage gets 403, and no context.
    $this->actingAs(mbbAdmin('support'), 'admin');
    $this->postJson('/admin-api/page-banners?brand='.$brand->id, ['super_sale_banner' => ['title_en' => 'NOPE'] + $cfg])->assertStatus(403);
    expect($this->getJson('/admin-api/storefront/context?path=/brands/medicube/')->json('salebanner'))->toBeNull();
    mbbFlush();
    expect(mbbBlock($this->get('/brands/medicube/')->getContent()))->toContain('PINK DAYS');

    // A guest: no save at all.
    auth('admin')->logout();
    $this->postJson('/admin-api/page-banners?brand='.$brand->id, ['super_sale_banner' => $cfg])->assertStatus(401);
});

it('offers Edit banner only on a brand that has one, and lists it in Pages → Page banners', function () {
    mbbCategory('medicube', 'Medicube');
    $brand = mbbBrand('medicube', 'Medicube');
    mbbBrand('anua-mbb', 'Anua MBB');
    mbbMigrate();
    $this->actingAs(mbbAdmin(), 'admin');

    expect($this->getJson('/admin-api/storefront/context?path=/brands/anua-mbb/')->json('salebanner'))->toBeNull();

    $payload = $this->getJson('/admin-api/page-banners')->assertOk()->json();
    expect($payload['brand_sale_banners'])->toHaveCount(1)
        ->and($payload['brand_sale_banners'][0]['id'])->toBe($brand->id)
        ->and($payload['brand_sale_banners'][0]['on'])->toBeTrue()
        ->and($payload['brand_sale_banners'][0]['url'])->toEndWith('/brands/medicube/')
        ->and(array_column($payload['brand_sale_addable'], 'name'))->toContain('Anua MBB')
        ->and(array_column($payload['brand_sale_addable'], 'id'))->not->toContain($brand->id);

    $screen = (string) file_get_contents(resource_path('views/admin/partials/page-banners-screen.blade.php'));
    expect(substr_count($screen, 'csbList() + bsbList()'))->toBe(1)
        ->and(substr_count($screen, "csbAdd('brand')"))->toBe(1);
});

it('copies the category\'s stored banner, or builds the same c1 one without it', function () {
    /*
     * DEFECT IT GUARDS: "the same banner" -- whatever he has made of the
     * category's banner in Edit banner is what the brand starts as.
     * MUTATION: build the brand's config without reading the category's
     * entry -> red (HIS WORDS missing).
     */
    $cat = mbbCategory('medicube', 'Medicube');
    $brand = mbbBrand('medicube', 'Medicube');
    mbbMigrate(true);
    $map = json_decode((string) DB::table('settings')->where('key', CategorySaleBanner::KEY)->value('value'), true);
    $map[$cat->id]['tagline_en'] = 'HIS WORDS';
    DB::table('settings')->where('key', CategorySaleBanner::KEY)->update(['value' => json_encode($map, JSON_UNESCAPED_UNICODE)]);
    DB::table('settings')->where('key', BrandSaleBanner::KEY)->delete();
    mbbFlush();
    mbbMigrate(false);
    expect(BrandSaleBanner::config(app(SettingsService::class)->all(), $brand->id)['tagline_en'])->toBe('HIS WORDS');

    // No Medicube category at all: the same c1 banner, built here.
    DB::table('settings')->whereIn('key', [BrandSaleBanner::KEY, CategorySaleBanner::KEY])->delete();
    $cat->forceFill(['slug' => 'medicube-gone'])->save();
    mbbFlush();
    mbbMigrate(false);
    $c = BrandSaleBanner::config(app(SettingsService::class)->all(), $brand->id);
    expect($c['on'])->toBeTrue()->and($c['gifts_on'])->toBeTrue()->and($c['template'])->toBe('c1')
        ->and($c['arch'])->toBeFalse()->and($c['title_en'])->toBe('MEDICUBE')
        ->and($c['tagline_en'])->toBe('THE LATEST FROM')->and($c['code'])->toBe('GLOW');
});

it('seeds the Medicube brand once and never overwrites a banner he already has', function () {
    /*
     * DEFECT IT GUARDS: a re-applied package putting the shipped banner back
     * over the one he edited, or wiping another brand's entry. MUTATION: drop
     * the array_key_exists() guard in 2028_03_06_100000 -> red.
     */
    mbbCategory('medicube', 'Medicube');
    $brand = mbbBrand('medicube', 'Medicube');
    $other = mbbBrand('anua-mbb', 'Anua MBB');
    app(SettingsService::class)->set(BrandSaleBanner::KEY, [
        $brand->id => ['title_en' => 'HIS OWN'] + SuperSaleBanner::defaults(),
        $other->id => ['title_en' => 'OTHER'] + SuperSaleBanner::defaults(),
    ]);
    mbbFlush();
    mbbMigrate();
    $stored = BrandSaleBanner::stored(app(SettingsService::class)->all());
    expect($stored[$brand->id]['title_en'])->toBe('HIS OWN')->and($stored[$other->id]['title_en'])->toBe('OTHER');

    // Twice on a fresh shop: the second run writes nothing.
    DB::table('settings')->where('key', BrandSaleBanner::KEY)->delete();
    mbbFlush();
    mbbMigrate(false);
    $once = DB::table('settings')->where('key', BrandSaleBanner::KEY)->value('value');
    mbbMigrate(false);
    expect(DB::table('settings')->where('key', BrandSaleBanner::KEY)->value('value'))->toBe($once)
        ->and(array_keys(json_decode((string) $once, true)))->toBe([$brand->id]);

    // No Medicube brand: nothing written.
    DB::table('settings')->where('key', BrandSaleBanner::KEY)->delete();
    $brand->forceFill(['slug' => 'medicube-old'])->save();
    mbbMigrate(false);
    expect(DB::table('settings')->where('key', BrandSaleBanner::KEY)->exists())->toBeFalse();
});
