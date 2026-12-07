<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Services\FreeGifts;
use App\Services\PageHeaders;
use App\Services\SettingsService;
use App\Support\CategorySaleBanner;
use App\Support\Locale;
use App\Support\SuperSaleBanner;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\PageBannersRoutes;

/**
 * The Super Sale banner on a category page (Lane MCB).
 *
 * The owner, 7 December: "i need the medicube banner, same like we have on
 * super sale page, along with the gifts strip. for this page:
 * /collections/medicube/". One config per category in `category_sale_banners`,
 * drawn by SuperSaleBanner's own view, partial and stylesheet.
 *
 * Mutation notes, each a line a case below goes red without:
 *   - ShopController's `$saleBanner = ... CategorySaleBanner::view(...)`      -> case 1, 2
 *   - shop.blade.php's `@if ($saleBanner ?? null)` block                      -> case 1, 2
 *   - CategorySaleBanner::view() reading `super_sale_banner` or ignoring the
 *     id (every category draws it)                                            -> case 3
 *   - SuperSaleBanner::view() not delegating to viewOf() unchanged            -> case 4
 *   - PageBannersApiController's `?category=` branch (saves to super_sale)    -> case 5
 *   - the migration's array_key_exists() guard (overwrites his banner)        -> case 7
 */
function csbAdmin(string $role = 'owner'): AdminUser
{
    return AdminUser::create(['name' => 'CSB '.$role, 'email' => 'csb-'.$role.'-'.uniqid().'@example.test', 'password' => 'secret-secret', 'role' => $role]);
}

function csbFlush(): void
{
    Setting::flushMap();
    SettingsService::forgetMemo();
    Cache::forget('kbb.settings');
    app()->forgetInstance(FreeGifts::class);
    app()->forgetInstance(PageHeaders::class);
}

function csbCategory(string $slug, string $name): Category
{
    $c = Category::create(['slug' => $slug, 'name' => $name, 'parent_id' => null]);
    $c->forceFill(['path' => $slug, 'depth' => 0])->save();
    $p = Product::create(['slug' => $slug.'-p-'.Str::random(5), 'name' => $name.' Cream', 'type' => 'simple', 'status' => 'publish',
        'is_visible' => true, 'price' => 9000, 'stock_status' => 'instock']);
    $p->categories()->syncWithoutDetaching([$c->id]);

    return $c->fresh();
}

/** A running gift range with one gift that has a photo, and the gift row on for every visitor. */
function csbGifts(): void
{
    $gift = Product::create([
        'slug' => 'csb-gift-'.Str::random(5), 'name' => 'Pink Mask', 'status' => 'publish', 'is_visible' => false, 'gift_only' => true,
        'type' => 'simple', 'price' => 2500, 'stock_status' => 'instock', 'manage_stock' => true, 'stock' => 50,
        'image' => '/uploads/csbt/pink-mask.webp',
    ]);
    $id = DB::table('free_gift_ranges')->insertGetId([
        'min_fils' => 0, 'max_fils' => null, 'label_en' => 'All', 'label_ar' => 'الكل',
        'sort' => 0, 'enabled' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('free_gift_range_items')->insert(['range_id' => $id, 'product_id' => $gift->id, 'quantity' => 1, 'kind' => 'mask', 'role' => 'primary', 'sort' => 0]);
    app(SettingsService::class)->set(FreeGifts::KEY, ['mode' => 'live']);
    csbFlush();
    app(FreeGifts::class)->compile();
    csbFlush();
}

function csbMigrate(): void
{
    (require database_path('migrations/2028_03_04_100000_medicube_category_sale_banner.php'))->up();
    csbFlush();
}

/** The banner block a page printed, or ''. */
function csbBlock(string $html): string
{
    return preg_match('#<div class="kbb-ssb[ "].*?</div></div>\n</div>#s', $html, $m) ? $m[0] : '';
}

beforeEach(function () {
    PageBannersRoutes::wire($this->app);
    DB::table('free_gift_ranges')->delete();
    DB::table('settings')->whereIn('key', [CategorySaleBanner::KEY, SuperSaleBanner::KEY])->delete();
    Setting::query()->updateOrCreate(['key' => Locale::SETTING_ENABLED], ['value' => '1', 'autoload' => true]);
    \App\Models\Coupon::create(['code' => 'GLOW', 'type' => 'fixed_cart', 'amount' => 1000]);
    csbFlush();
});

it('draws the Medicube sale banner and its gifts strip on /collections/medicube/, English and Arabic', function () {
    /*
     * DEFECT IT GUARDS: the owner asked for the Super Sale banner "along with
     * the gifts strip" on the Medicube page, and the banner was only ever
     * drawn on /super-sale/ -- the category page showed its picture header
     * and nothing else. Without the controller line or the view block the
     * page has no .kbb-ssb at all. MUTATION: drop `$saleBanner = ...` in
     * ShopController -> red.
     */
    csbCategory('medicube', 'Medicube');
    csbGifts();
    csbMigrate();

    $en = $this->get('/collections/medicube/')->assertOk()->getContent();
    $block = csbBlock($en);

    expect($block)->toContain('MEDICUBE')
        ->and($block)->toContain('UNWRAP YOUR PINK GLOW WITH')
        ->and($block)->toContain('class="ssb-gifts"')
        ->and($block)->toContain('/pink-mask.webp')
        ->and($block)->toContain('ssb-t-w3')
        ->and($block)->toContain('<svg')                     // the tabby / tamara marks
        ->and($en)->toContain('<style id="kbb-ssb-css">')
        ->and($en)->toContain('<h1 class="kbb-csb-h">Medicube</h1>')
        ->and(substr_count($en, '<h1'))->toBe(1)             // one heading, the category's
        ->and(substr_count($en, 'class="kbb-ssb'))->toBe(1);

    $ar = $this->get('/ar/collections/medicube/')->assertOk()->getContent();
    $arBlock = csbBlock($ar);
    expect($arBlock)->toContain('dir="rtl"')
        ->and($arBlock)->toContain('ميديكوب')
        ->and($arBlock)->toContain('اكتشفي إشراقتكِ الوردية مع')
        ->and($arBlock)->toContain('class="ssb-gifts"');
});

it('costs at most the one gift query the Super Sale banner costs, and only with its gifts on', function () {
    /*
     * DEFECT IT GUARDS: a banner that reads its own row, or asks for gifts
     * twice, on every category page. Speed is frozen: the config rides on the
     * settings map the request has already read, and the gift row is
     * FreeGifts' one product query. MUTATION: read the row with
     * Setting::query() in CategorySaleBanner::view() -> red (+1 and more).
     */
    $cat = csbCategory('medicube', 'Medicube');
    csbGifts();
    $this->get('/collections/medicube/')->assertOk();   // warm caches

    $count = function (): int {
        csbFlush();
        $this->get('/collections/medicube/')->assertOk();   // warm the settings cache
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/collections/medicube/')->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };

    $before = $count();
    app(SettingsService::class)->set(CategorySaleBanner::KEY, [$cat->id => ['gifts_on' => false] + SuperSaleBanner::defaults()]);
    $noGifts = $count();
    app(SettingsService::class)->set(CategorySaleBanner::KEY, [$cat->id => SuperSaleBanner::defaults()]);
    $withGifts = $count();

    expect($noGifts)->toBe($before)
        ->and($withGifts)->toBeLessThanOrEqual($before + 1);
});

it('draws nothing on a category without a banner of its own, byte for byte', function () {
    /*
     * DEFECT IT GUARDS: the banner leaking onto every category once one has
     * it -- keyed by nothing, or by `super_sale_banner`. Skincare must print
     * exactly the page it printed before Medicube's banner existed.
     * MUTATION: CategorySaleBanner::view() ignoring the id -> red.
     */
    csbCategory('medicube', 'Medicube');
    csbCategory('skincare-csb', 'Skincare CSB');
    csbGifts();

    $before = $this->get('/collections/skincare-csb/')->assertOk()->getContent();
    csbMigrate();
    $after = $this->get('/collections/skincare-csb/')->assertOk()->getContent();

    expect($after)->not->toContain('kbb-ssb')
        ->and($after)->not->toContain('kbb-csb')
        ->and($after)->toBe($before);
});

it('leaves /super-sale/ exactly as it was', function () {
    /*
     * DEFECT IT GUARDS: the refactor of SuperSaleBanner::view() into viewOf()
     * changing a byte of /super-sale/, or a category's banner writing into
     * the Super Sale row. MUTATION: make view() pass a different config to
     * viewOf() -> red.
     */
    csbCategory('medicube', 'Medicube');
    csbGifts();
    $before = $this->get('/super-sale/')->assertOk()->getContent();
    csbMigrate();
    $after = $this->get('/super-sale/')->assertOk()->getContent();

    expect($after)->toBe($before)
        ->and($after)->not->toContain('UNWRAP YOUR PINK GLOW')
        ->and(DB::table('settings')->where('key', SuperSaleBanner::KEY)->exists())->toBeFalse();
});

it('saves a category\'s banner from Edit banner, to that category only, under pagebanners.manage', function () {
    /*
     * DEFECT IT GUARDS: the on-page editor on /collections/medicube/ saving
     * into /super-sale/'s banner (the endpoint it shares), or into every
     * category, or for a role without the capability. MUTATION: drop the
     * `?category=` branch in PageBannersApiController::save() -> red (the
     * title lands on /super-sale/).
     */
    $cat = csbCategory('medicube', 'Medicube');
    csbMigrate();
    $this->actingAs(csbAdmin(), 'admin');

    $ctx = $this->getJson('/admin-api/storefront/context?path=/collections/medicube/')->assertOk()->json('salebanner');
    expect($ctx['endpoints']['save'])->toEndWith('/admin-api/page-banners?category='.$cat->id)
        ->and($ctx['target']['id'])->toBe($cat->id)
        ->and($ctx['config']['title_en'])->toBe('MEDICUBE')
        ->and($ctx['draft_key'])->toBe('kbb_ssb_draft_c'.$cat->id);

    $cfg = ['title_en' => 'PINK DAYS'] + $ctx['config'];
    $res = $this->postJson('/admin-api/page-banners?category='.$cat->id, ['super_sale_banner' => $cfg])->assertOk();
    expect($res->json('sale_banner.config.title_en'))->toBe('PINK DAYS');
    csbFlush();
    expect(csbBlock($this->get('/collections/medicube/')->getContent()))->toContain('PINK DAYS')
        ->and(csbBlock($this->get('/super-sale/')->getContent()))->not->toContain('PINK DAYS')
        ->and(DB::table('settings')->where('key', SuperSaleBanner::KEY)->exists())->toBeFalse();

    // A select stores one of its own options or nothing at all.
    $this->postJson('/admin-api/page-banners?category='.$cat->id, ['super_sale_banner' => ['template' => 'evil'] + $cfg])->assertStatus(422);
    // A picture address must be http(s) or root-relative.
    $this->postJson('/admin-api/page-banners?category='.$cat->id, ['super_sale_banner' => ['model' => 'javascript:alert(1)'] + $cfg])->assertStatus(422);
    // No such category, and a malformed id: refused, nothing written.
    $this->postJson('/admin-api/page-banners?category=999999', ['super_sale_banner' => $cfg])->assertStatus(422);
    $this->postJson('/admin-api/page-banners?category=1x', ['super_sale_banner' => $cfg])->assertStatus(422);
    csbFlush();
    expect(array_keys(CategorySaleBanner::stored(app(SettingsService::class)->all())))->toBe([$cat->id]);

    // A role without pagebanners.manage: 403, fails closed.
    $this->actingAs(csbAdmin('support'), 'admin');
    $this->postJson('/admin-api/page-banners?category='.$cat->id, ['super_sale_banner' => ['title_en' => 'NOPE'] + $cfg])->assertStatus(403);
    csbFlush();
    expect(csbBlock($this->get('/collections/medicube/')->getContent()))->toContain('PINK DAYS');
});

it('offers Edit banner only on a category that has one, and lists it in Pages → Page banners', function () {
    $cat = csbCategory('medicube', 'Medicube');
    csbCategory('skincare-csb', 'Skincare CSB');
    csbMigrate();
    $this->actingAs(csbAdmin(), 'admin');

    expect($this->getJson('/admin-api/storefront/context?path=/collections/skincare-csb/')->json('salebanner'))->toBeNull()
        ->and($this->getJson('/admin-api/storefront/context?path=/super-sale/')->json('salebanner.endpoints.save'))->toEndWith('/admin-api/page-banners');

    $payload = $this->getJson('/admin-api/page-banners')->assertOk()->json();
    expect($payload['category_sale_banners'])->toHaveCount(1)
        ->and($payload['category_sale_banners'][0]['id'])->toBe($cat->id)
        ->and($payload['category_sale_banners'][0]['on'])->toBeTrue()
        ->and(array_column($payload['category_sale_addable'], 'name'))->toContain('Skincare CSB')
        ->and(array_column($payload['category_sale_addable'], 'id'))->not->toContain($cat->id);
});

it('seeds Medicube once and never overwrites a banner he already has', function () {
    /*
     * DEFECT IT GUARDS: a re-applied package (or a second run) putting the
     * shipped wording back over the banner he edited, or wiping another
     * category's entry. MUTATION: drop the array_key_exists() guard in the
     * migration -> red.
     */
    $cat = csbCategory('medicube', 'Medicube');
    $other = csbCategory('skincare-csb', 'Skincare CSB');
    $mine = ['title_en' => 'HIS OWN'] + SuperSaleBanner::defaults();
    app(SettingsService::class)->set(CategorySaleBanner::KEY, [$cat->id => $mine, $other->id => ['title_en' => 'OTHER'] + SuperSaleBanner::defaults()]);
    csbFlush();

    csbMigrate();
    $stored = CategorySaleBanner::stored(app(SettingsService::class)->all());
    expect($stored[$cat->id]['title_en'])->toBe('HIS OWN')
        ->and($stored[$other->id]['title_en'])->toBe('OTHER');

    // Without Medicube there is nothing to seed and nothing is written.
    DB::table('settings')->where('key', CategorySaleBanner::KEY)->delete();
    $cat->forceFill(['slug' => 'medicube-old'])->save();
    csbMigrate();
    expect(DB::table('settings')->where('key', CategorySaleBanner::KEY)->exists())->toBeFalse();

    // And on a fresh shop it seeds the owner's banner, on, gifts on, with a real coupon only.
    $cat->forceFill(['slug' => 'medicube'])->save();
    csbMigrate();
    $c = CategorySaleBanner::config(app(SettingsService::class)->all(), $cat->id);
    expect($c['on'])->toBeTrue()->and($c['gifts_on'])->toBeTrue()->and($c['logos'])->toBeTrue()
        ->and($c['title_ar'])->toBe('ميديكوب')
        ->and($c['code'])->toBe('GLOW');
});
