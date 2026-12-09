<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Services\FreeGifts;
use App\Services\PageHeaders;
use App\Services\SettingsService;
use App\Support\ChristmasSale;
use App\Support\Locale;
use App\Support\SuperSaleBanner;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\PageBannersRoutes;

/**
 * /christmas-sale/ -- /super-sale/'s products under a Christmas title and
 * banner. The owner, 9 December 2026: "duplicate page of super sale with new
 * url /christmas-sale/ ... rest the products will remain same in both, and on
 * updates of products will remain same."
 *
 * Mutation notes:
 *   - drop the route in routes/web.php                                -> case 1 (404)
 *   - give the route its own key / product query                       -> case 2 (lists differ)
 *   - CollectionController not overriding $title on the variant        -> case 1
 *   - ChristmasSale::config() not replacing the banner title           -> case 1
 *   - the ?page= branch in PageBannersApiController::save()            -> case 3 (lands on /super-sale/)
 */
function xsAdmin(string $role = 'owner'): AdminUser
{
    return AdminUser::create(['name' => 'XS '.$role, 'email' => 'xs-'.$role.'-'.uniqid().'@example.test', 'password' => 'secret-secret', 'role' => $role]);
}

function xsFlush(): void
{
    Setting::flushMap();
    SettingsService::forgetMemo();
    Cache::forget('kbb.settings');
    app()->forgetInstance(FreeGifts::class);
    app()->forgetInstance(PageHeaders::class);
}

function xsSlugs(string $html): array
{
    preg_match_all('#/product/(xs-[a-z0-9-]+)/#', $html, $m);

    return array_values(array_unique($m[1]));
}

function xsBlock(string $html): string
{
    return preg_match('#<div class="kbb-ssb[ "].*?</div></div>\n</div>#s', $html, $m) ? $m[0] : '';
}

beforeEach(function () {
    PageBannersRoutes::wire($this->app);
    DB::table('settings')->whereIn('key', [ChristmasSale::KEY, SuperSaleBanner::KEY])->delete();
    Setting::query()->updateOrCreate(['key' => Locale::SETTING_ENABLED], ['value' => '1', 'autoload' => true]);
    \App\Models\Coupon::create(['code' => 'GLOW', 'type' => 'fixed_cart', 'amount' => 1000]);
    $cat = Category::create(['name' => 'Super Sale', 'slug' => 'super-sale', 'path' => 'super-sale']);
    foreach (['xs-a' => 2, 'xs-b' => 1, 'xs-c' => 3] as $slug => $pos) {
        $p = Product::create(['slug' => $slug, 'name' => strtoupper($slug).' Cream', 'type' => 'simple', 'status' => 'publish',
            'is_visible' => true, 'price' => 9000, 'sale_price' => 7000, 'position' => $pos, 'stock_status' => 'instock']);
        $p->categories()->syncWithoutDetaching([$cat->id => ['category_position' => $pos]]);
    }
    xsFlush();
});

it('answers /christmas-sale/ with a Christmas title and banner, English and Arabic', function () {
    $html = $this->get('/christmas-sale/')->assertOk()->getContent();
    expect($html)->toContain('<title>Christmas Sale')
        ->and(xsBlock($html))->toContain('CHRISTMAS SALE')
        ->and(xsBlock($html))->not->toContain('SUPER SALE')
        ->and($html)->toContain('/christmas-sale/"');

    $ar = $this->get('/ar/christmas-sale/')->assertOk()->getContent();
    expect(xsBlock($ar))->toContain('تخفيضات الكريسماس')
        ->and($ar)->toContain('تخفيضات الكريسماس');

    // /super-sale/ keeps its own words.
    $ss = $this->get('/super-sale/')->assertOk()->getContent();
    expect(xsBlock($ss))->toContain('SUPER SALE')->and($ss)->not->toContain('CHRISTMAS SALE');
});

it('lists exactly the Super Sale products in the same order, and follows every change to them', function () {
    expect(xsSlugs($this->get('/christmas-sale/')->getContent()))
        ->toBe(xsSlugs($this->get('/super-sale/')->getContent()))
        ->toBe(['xs-b', 'xs-a', 'xs-c']);

    // Reorder and remove on Super Sale: Christmas follows with no second list.
    $cat = Category::where('slug', 'super-sale')->first();
    $cat->products()->updateExistingPivot(Product::where('slug', 'xs-c')->value('id'), ['category_position' => 0]);
    $cat->products()->detach(Product::where('slug', 'xs-a')->value('id'));
    xsFlush();

    expect(xsSlugs($this->get('/christmas-sale/')->getContent()))
        ->toBe(xsSlugs($this->get('/super-sale/')->getContent()))
        ->toBe(['xs-c', 'xs-b']);
});

it('edits and saves the Christmas banner apart from Super Sale\'s, under pagebanners.manage', function () {
    $this->actingAs(xsAdmin(), 'admin');

    $ctx = $this->getJson('/admin-api/storefront/context?path=/christmas-sale/')->assertOk()->json('salebanner');
    expect($ctx['endpoints']['save'])->toEndWith('/admin-api/page-banners?page=christmas')
        ->and($ctx['config']['title_en'])->toBe('CHRISTMAS SALE')
        ->and($ctx['draft_key'])->toBe('kbb_ssb_draft_c0');

    // /super-sale/'s editor still edits Super Sale.
    $ss = $this->getJson('/admin-api/storefront/context?path=/super-sale/')->assertOk()->json('salebanner');
    expect($ss['endpoints']['save'])->toEndWith('/admin-api/page-banners');

    $cfg = ['title_en' => 'MERRY GLOW'] + $ctx['config'];
    $this->postJson('/admin-api/page-banners?page=christmas', ['super_sale_banner' => $cfg])->assertOk();
    xsFlush();
    expect(xsBlock($this->get('/christmas-sale/')->getContent()))->toContain('MERRY GLOW')
        ->and(xsBlock($this->get('/super-sale/')->getContent()))->not->toContain('MERRY GLOW')
        ->and(DB::table('settings')->where('key', SuperSaleBanner::KEY)->exists())->toBeFalse();

    // Unknown page, a bad template: refused, nothing written.
    $this->postJson('/admin-api/page-banners?page=evil', ['super_sale_banner' => $cfg])->assertStatus(422);
    $this->postJson('/admin-api/page-banners?page=christmas', ['super_sale_banner' => ['template' => 'evil'] + $cfg])->assertStatus(422);

    // No capability: fails closed.
    $this->actingAs(xsAdmin('support'), 'admin');
    $this->postJson('/admin-api/page-banners?page=christmas', ['super_sale_banner' => ['title_en' => 'NOPE'] + $cfg])->assertStatus(403);
    xsFlush();
    expect(xsBlock($this->get('/christmas-sale/')->getContent()))->toContain('MERRY GLOW');
});
