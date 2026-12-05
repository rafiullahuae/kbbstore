<?php

declare(strict_types=1);

/**
 * 2.60.691 -- Winter templates for the Super Sale banner (the owner, 5 Dec 2026:
 * "need some more banners, related to winter. and need full controls").
 *
 * The defects these would catch on the shop: a Winter pick the picker never
 * offers, one that draws English words on /ar/, snow art that reaches a banner
 * that never asked for it, and a template whose words the owner cannot change.
 */

use App\Models\Setting;
use App\Services\FreeGifts;
use App\Services\PageHeaders;
use App\Services\SettingsService;
use App\Support\Locale;
use App\Support\SaleTemplates;
use App\Support\SuperSaleBanner;
use Illuminate\Support\Facades\DB;
use Tests\Support\PageBannersRoutes;

function wtSet(array $c): void
{
    app(SettingsService::class)->set(SuperSaleBanner::KEY, $c);
    Setting::flushMap();
    SettingsService::forgetMemo();
    app()->forgetInstance(FreeGifts::class);
    app()->forgetInstance(PageHeaders::class);
}

beforeEach(function () {
    PageBannersRoutes::wire($this->app);
    Setting::query()->updateOrCreate(['key' => Locale::SETTING_ENABLED], ['value' => '1', 'autoload' => true]);
    \App\Models\Coupon::create(['code' => 'GLOW', 'type' => 'fixed_cart', 'amount' => 1000]);
    DB::table('settings')->where('key', SuperSaleBanner::KEY)->delete();
    \Illuminate\Support\Facades\Cache::forget('kbb.settings');
    \App\Models\Product::create(['slug' => 'wt-sale-1', 'name' => 'WT Sale 1', 'type' => 'simple', 'status' => 'publish',
        'is_visible' => true, 'price' => 2000, 'sale_price' => 1000, 'stock_status' => 'instock']);
});

it('offers four Winter templates in the picker, in English and Arabic', function () {
    // MUTATION: drop 'w1' from SuperSaleBanner::TEMPLATES and the picker never offers it (has() is false) -- red.
    $offered = array_column(SaleTemplates::forEditor(), 'key');
    foreach (['w1', 'w2', 'w3', 'w4'] as $key) {
        expect(SaleTemplates::has($key))->toBeTrue()
            ->and($offered)->toContain($key)
            ->and(SaleTemplates::family($key))->toBe('w');
        $c = SuperSaleBanner::withTemplate(SuperSaleBanner::defaults(), $key);
        expect($c['title_en'])->toBe('WINTER MEGA SALE')->and($c['title_ar'])->toBe('تخفيضات الشتاء الكبرى')
            ->and($c['code'])->toBe('GLOW');
    }
});

it('draws each Winter banner with its snow, and its own Arabic on /ar/super-sale/', function () {
    foreach (['w1', 'w2', 'w3', 'w4'] as $key) {
        wtSet(SuperSaleBanner::withTemplate(SuperSaleBanner::defaults(), $key));
        $en = $this->get('/super-sale/')->assertOk()->getContent();
        expect($en)->toContain('<div class="kbb-ssb ssb-t-'.$key.'" dir="ltr" data-ssb>')
            ->and($en)->toContain('WINTER MEGA SALE')
            ->and($en)->toContain('.kbb-ssb.ssb-t-'.$key.' .ssb-hero::before{content:"";position:absolute;inset:0;pointer-events:none;background:url("data:image/svg+xml,');
        $ar = $this->get('/ar/super-sale/')->assertOk()->getContent();
        expect($ar)->toContain('<div class="kbb-ssb ssb-t-'.$key.'" dir="rtl" data-ssb>')
            ->and($ar)->toContain('تخفيضات الشتاء الكبرى')
            ->and($ar)->not->toContain('WINTER MEGA SALE');
    }
});

it('keeps every word his: what he types over a Winter template is what the shop shows, escaped', function () {
    $c = SuperSaleBanner::withTemplate(SuperSaleBanner::defaults(), 'w2');
    wtSet(['title_en' => 'SNOW & ICE "SALE" <b>NOW</b>', 'tagline_en' => 'Cosy & warm'] + $c);
    $html = $this->get('/super-sale/')->assertOk()->getContent();
    // Tags stripped on the way in (SuperSaleBanner::text()), the rest printed escaped.
    expect($html)->toContain('<div class="ssb-super">SNOW &amp; ICE &quot;SALE&quot; NOW</div>')
        ->and($html)->toContain('Cosy &amp; warm')->and($html)->not->toContain('<b>NOW</b>');
});

it('prints no snow on a banner that never picked Winter', function () {
    // MUTATION: put {SNOW_W} into SuperSaleBanner::css() and this is red.
    foreach (['super', 'n1', 'b1'] as $key) {
        wtSet(SuperSaleBanner::withTemplate(SuperSaleBanner::defaults(), $key));
        $html = $this->get('/super-sale/')->assertOk()->getContent();
        expect($html)->not->toContain('ssb-t-w')
            ->and(str_contains($html, substr(SaleTemplates::css('w1'), strpos(SaleTemplates::css('w1'), 'data:image'), 120)))->toBeFalse();
    }
});
