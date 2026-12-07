<?php

declare(strict_types=1);

use App\Models\Brand;
use App\Models\Product;
use App\Models\Setting;
use App\Services\SettingsService;
use App\Support\BrandSaleBanner;
use App\Support\SuperSaleBanner;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * A brand page's breadcrumb, evenly spaced (Lane BCS).
 *
 * The owner, 7 December, with a picture of /brands/medicube/ on a phone: "on
 * the brands pages in mobile and desktop, the breadcrum spacing issue, plz
 * make minimal spacing, but equal up and down". On the live shop the trail's
 * words sat 29px under the header (the page's 22px top padding plus the
 * trail's own 5px) and 2px over the banner. Measured in Chromium after the
 * fix: 8px above and 8px below, at 390 and 1280, English and Arabic, with the
 * sale banner and with a plain brand header (docs/lane-bcs-shots/).
 *
 * Mutation notes, each a line a case below goes red without:
 *   - brands.blade.php's `:root body .brw>.brw-crumb:not(:has(+.brw-h1))` rule -> case 1
 *   - its `:not(:has(+.brw-h1))` (the /brands/ index moves too)                  -> case 2
 *   - `.brw>.kbb-csbw{margin-top:0}` in the banner's own style tag              -> case 3
 */
function bcsBrand(string $slug, string $name): Brand
{
    $b = Brand::query()->firstOrCreate(['slug' => $slug], ['name' => $name]);
    Product::create(['slug' => $slug.'-p-'.Str::random(4), 'name' => $name.' Cream', 'type' => 'simple', 'status' => 'publish',
        'is_visible' => true, 'price' => 9000, 'stock_status' => 'instock', 'brand_id' => $b->id]);

    return $b->fresh();
}

function bcsFlush(): void
{
    Setting::flushMap();
    SettingsService::forgetMemo();
    Cache::forget('kbb.settings');
}

const BCS_RULE = ':root body .brw>.brw-crumb:not(:has(+.brw-h1)){margin-top:-16px;padding-top:0;padding-bottom:6px}';

it('pulls a brand page\'s trail up to 8px under the header, with 8px under its words, and prints that once', function () {
    bcsBrand('bcs-plain', 'Plain Brand');
    bcsFlush();

    $html = $this->get('/brands/bcs-plain/')->assertOk()->getContent();

    // -16px of the page's 22px top padding, none of the trail's own above, 6px
    // below: words 8px from the header and (with their 2px half-leading) 8px
    // from the brand header. (0,4,1) outranks the sliders' (0,2,1).
    expect(substr_count($html, BCS_RULE))->toBe(1)
        // The trail is still followed directly by the brand's own header, which the rule relies on.
        ->and($html)->toMatch('#<nav class="brw-crumb"[^>]*>.*?</nav>\s*(?:<!--.*?-->\s*)*<div class="brw-phw"#s');
});

it('leaves the /brands/ index trail as it was: it is followed by its heading, which the rule excludes', function () {
    bcsBrand('bcs-plain', 'Plain Brand');
    bcsFlush();

    $html = $this->get('/brands/')->assertOk()->getContent();

    expect($html)->toMatch('#<nav class="brw-crumb"[^>]*>.*?</nav>\s*<h1 class="brw-h1">#s')
        ->and(BCS_RULE)->toContain(':not(:has(+.brw-h1))');
});

it('drops the sale banner\'s own 2px top margin on a brand page, so the gap under the trail is 8 there too', function () {
    $brand = bcsBrand('bcs-sale', 'Sale Brand');
    app(SettingsService::class)->set(BrandSaleBanner::KEY, [$brand->id => SuperSaleBanner::defaults()]);
    bcsFlush();

    $html = $this->get('/brands/bcs-sale/')->assertOk()->getContent();

    expect($html)->toContain('<style id="kbb-csb-css">')
        ->and(substr_count($html, '.brw>.kbb-csbw{margin-top:0}</style>'))->toBe(1)
        ->and(substr_count($html, BCS_RULE))->toBe(1);
});
