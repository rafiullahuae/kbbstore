<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\Brand;
use App\Models\BrandBanner;
use App\Models\Product;
use App\Services\BrandBanners;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Appearance → Banners → Brand banners (16 December 2026).
 *
 * One banner per product, rotating in ONE live banner on the homepage when the
 * switch "Replace the homepage banner with brand banners" is on. Off, the shop
 * must be exactly what it was: the switch is read from the settings map the
 * request already holds, so off costs no query at all.
 */
function bbbOwner(string $role = 'owner'): AdminUser
{
    $u = AdminUser::create([
        'name' => 'BB '.$role, 'email' => 'bb-'.$role.'-'.uniqid().'@example.com',
        'password' => Hash::make('secret-secret'), 'role' => $role,
    ]);
    test()->actingAs($u, 'admin');

    return $u;
}

/** $n live banners, each on its own published product. */
function bbbSeed(int $n, array $over = []): array
{
    BrandBanner::query()->delete();
    $brand = Brand::firstOrCreate(['slug' => 'anua'], ['name' => 'Anua', 'position' => 1]);
    $ids = [];

    foreach (range(1, $n) as $i) {
        $p = Product::create([
            'name' => 'Anua Product '.$i.' '.uniqid(), 'slug' => 'bb-p-'.$i.'-'.uniqid(), 'sku' => 'BB-'.uniqid(),
            'brand_id' => $brand->id, 'type' => 'simple', 'status' => 'publish', 'is_visible' => true,
            'price' => 12345, 'stock_status' => 'instock',
        ]);
        $ids[] = BrandBanner::create($over + [
            'product_id' => $p->id, 'word' => 'SPRITZ', 'title' => 'Mist '.$i, 'side' => 'Mist. Glow.',
            'description' => 'Pocket-size hydration.', 'tags' => json_encode(['PDRN']),
            'colors' => json_encode(BrandBanners::DEFAULT_COLOURS), 'image' => 'uploads/brand-banners/p-x.webp',
            'image_w' => 600, 'image_h' => 800, 'small' => false,
            'elements' => json_encode([['src' => 'uploads/brand-banners/lotus.webp', 'iw' => 400, 'ih' => 300,
                'x' => 20, 'y' => 70, 's' => 14, 'r' => 0, 'd' => 10, 'blur' => 0, 'op' => 1]]),
            'active' => true, 'position' => $i,
        ])->id;
    }

    return $ids;
}

function bbbHomeQueries(): int
{
    test()->get('/');
    DB::flushQueryLog();
    DB::enableQueryLog();
    test()->get('/')->assertOk();
    $n = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $n;
}

it('is wired up exactly once: routes and the admin panel', function () {
    // Zero is "built, never wired up"; two registers the routes twice and
    // mounts the panel twice on the Banners screen.
    $web = (string) file_get_contents(base_path('routes/web.php'));
    $app = (string) file_get_contents(resource_path('views/admin/app.blade.php'));

    expect(substr_count($web, "require __DIR__.'/brand-banners-admin.php';"))->toBe(1)
        ->and(substr_count($app, "@include('admin.partials.brand-banners-panel')"))->toBe(1);
});

it('ships switched off and leaves the homepage alone while off', function () {
    /*
     * The package installs; nothing on the shop moves until the owner turns the
     * switch on. MUTATION: drop the `on()` short-circuit at the top of
     * BrandBanners::forHome() and the query count goes up by one, and with the
     * switch defaulting on the brand banner replaces the homepage banner.
     */
    expect(app(BrandBanners::class)->on())->toBeFalse();

    BrandBanner::query()->delete();
    $bare = bbbHomeQueries();
    $html = (string) test()->get('/')->getContent();

    bbbSeed(5);

    expect(bbbHomeQueries())->toBe($bare)
        ->and((string) test()->get('/')->getContent())->toBe($html)
        ->and($html)->not->toContain('id="kbbb"');
});

it('replaces the homepage banner with one rotating brand banner when on', function () {
    // One banner on the page, never two: the hero and the strips follow the
    // same $bnSection. One H1. The button opens the brand page, the label
    // reads "From ANUA" with only the brand bold, and no price is printed.
    bbbSeed(3);
    app(BrandBanners::class)->setOn(true);

    $html = (string) test()->get('/')->assertOk()->getContent();

    expect(substr_count($html, 'id="kbbb"'))->toBe(1)
        ->and(substr_count($html, 'class="bb-sl'))->toBe(3)
        ->and(substr_count(strtolower($html), '<h1'))->toBe(1)
        ->and($html)->toContain('More from <b>Anua</b>')
        ->and($html)->toContain('From <b>Anua</b>');

    $banner = substr($html, (int) strpos($html, 'id="kbbb"'));
    $banner = substr($banner, 0, (int) strpos($banner, '</section>'));

    expect($banner)->not->toContain('123.45')->not->toContain('AED')
        ->and($banner)->toContain('href="/brands/anua/"');
});

it('costs one query when on, the same for 3 banners as for 40', function () {
    // The page cost stays flat as the list grows: one joined query, no N+1
    // per banner for its product or brand.
    app(BrandBanners::class)->setOn(true);
    bbbSeed(3);
    $three = bbbHomeQueries();
    bbbSeed(40);

    expect(bbbHomeQueries())->toBe($three);
});

it('skips a banner whose product is hidden or unpublished', function () {
    $ids = bbbSeed(2);
    app(BrandBanners::class)->setOn(true);
    Product::query()->whereKey(BrandBanner::find($ids[0])->product_id)->update(['status' => 'draft']);

    $html = (string) test()->get('/')->getContent();

    expect(substr_count($html, 'class="bb-sl'))->toBe(1);
});

it('falls back to the usual banner when no brand banner can show', function () {
    BrandBanner::query()->delete();
    app(BrandBanners::class)->setOn(true);

    expect((string) test()->get('/')->assertOk()->getContent())->not->toContain('id="kbbb"');
});

it('escapes the text the owner types', function () {
    $ids = bbbSeed(1, ['title' => '<script>alert(1)</script>Mist']);
    app(BrandBanners::class)->setOn(true);
    $html = (string) test()->get('/')->getContent();

    expect($html)->not->toContain('<script>alert(1)</script>Mist')
        ->and($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;Mist');
});

it('refuses a script link, a path outside uploads and style injection on save', function () {
    // MUTATION: let safeLink() pass any string and the javascript: link saves.
    $b = BrandBanner::find(bbbSeed(1)[0]);
    $svc = app(BrandBanners::class);

    expect($svc->save($b, ['button_url' => 'javascript:alert(1)'])['ok'])->toBeFalse()
        ->and($svc->save($b, ['button_url' => '//evil.example/x'])['ok'])->toBeFalse()
        ->and($svc->save($b, ['image' => 'uploads/../.env'])['ok'])->toBeFalse()
        ->and($svc->save($b, ['image' => 'uploads/x.php'])['ok'])->toBeFalse()
        ->and($svc->save($b, ['button_url' => 'https://kbeautybliss.com/sale/'])['ok'])->toBeTrue();

    $svc->save($b, ['colors' => ['red;background:url(x)', '#112233'], 'elements' => [[
        'src' => 'uploads/brand-banners/lotus.webp', 'x' => '1;background:url(x)', 'y' => 999, 's' => 'x', 'r' => 0,
    ]]]);
    $b->refresh();
    $colours = json_decode((string) $b->colors, true);
    $el = json_decode((string) $b->elements, true)[0];

    expect($colours[0])->toBe(BrandBanners::DEFAULT_COLOURS[0])
        ->and($colours[1])->toBe('#112233')
        ->and($el['x'])->toBeNumeric()->and($el['y'])->toBeLessThanOrEqual(100);

    app(BrandBanners::class)->setOn(true);
    $html = (string) test()->get('/')->getContent();
    expect($html)->not->toContain('url(x)');
});

it('guards every endpoint: support refused, editor and owner admitted, guest refused', function () {
    $id = bbbSeed(1)[0];

    test()->getJson('/admin-api/banners/brand')->assertStatus(401);

    bbbOwner('support');
    test()->getJson('/admin-api/banners/brand')->assertForbidden();
    test()->postJson('/admin-api/banners/brand/switch', ['on' => true])->assertForbidden();
    test()->putJson('/admin-api/banners/brand/'.$id, ['word' => 'X'])->assertForbidden();
    test()->deleteJson('/admin-api/banners/brand/'.$id)->assertForbidden();
    expect(app(BrandBanners::class)->on())->toBeFalse();

    bbbOwner('owner');
    test()->getJson('/admin-api/banners/brand')->assertOk()->assertJsonPath('on', false);
    test()->postJson('/admin-api/banners/brand/switch', ['on' => true])->assertOk()->assertJsonPath('on', true);
    test()->putJson('/admin-api/banners/brand/'.$id, ['word' => 'glow'])->assertOk();
    expect(BrandBanner::find($id)->word)->toBe('GLOW');
});

it('seeds the sixteen approved banners once, switched off when the product is missing', function () {
    // Re-running the seed never overwrites the owner's edits: rows are only
    // inserted into an empty table.
    BrandBanner::query()->delete();
    $m = require database_path('migrations/2028_03_16_100100_brand_banners_seed.php');
    $m->up();

    expect(BrandBanner::count())->toBe(16)
        ->and(BrandBanner::where('active', true)->count())->toBe(0);

    BrandBanner::query()->first()->update(['word' => 'MINE']);
    $m->up();

    expect(BrandBanner::count())->toBe(16)
        ->and(BrandBanner::where('word', 'MINE')->count())->toBe(1);
});

it('gives every banner its own bubbles, fixed per banner, and no big ones', function () {
    // The owner, 16 Dec: every banner had the same bubbles in the same places,
    // and then "get rid of that big bubbles". MUTATION: seed bubbles()
    // with a constant instead of the id and the first expectation is red.
    $a = BrandBanners::bubbles(1);
    $b = BrandBanners::bubbles(2);

    expect($a)->not->toBe($b)
        ->and(BrandBanners::bubbles(1))->toBe($a)
        ->and(count($a))->toBe(7);

    foreach ([$a, $b] as $set) {
        foreach ($set as $style) {
            // Numbers only: printed into a style attribute.
            expect($style)->toMatch('/^--x:-?[\d.]+%;--y:-?[\d.]+%;--s:[\d.]+;--d:\d+s;--l:-\d+s;--dx:-?1cqw;--bo:[\d.]+;--bt:rgba\([\d,]+,\.7\)$/');
            preg_match('/--s:([\d.]+);/', $style, $m);
            expect((float) $m[1])->toBeLessThanOrEqual(13);
        }
    }
});

it('takes no padding from the site section rules, so its sizes match the preview', function () {
    // The site gives every <section> 52px top and bottom padding. On a size
    // container that padding comes off the height every cqh is measured from:
    // 104px shorter, so on a 390x844 phone the banner fell under its 540px
    // short-screen rule and hid its tags, and every product sat off its mark.
    // MUTATION: drop `padding:0` from the .kbbb rule and this is red.
    $css = (string) file_get_contents(resource_path('views/partials/home/brand-banner.blade.php'));

    expect($css)->toMatch('/\.kbbb\{[^}]*container-type:size;padding:0;margin:0;/');
});

it('lets the owner set the phone height, 60% unless changed, 40 to 90', function () {
    // The owner, 17 Dec: "give control over height on mobile, make it 60% by
    // default". MUTATION: print 70 instead of mobileHeight() and the first
    // expectation on the page is red.
    $svc = app(BrandBanners::class);
    expect($svc->mobileHeight())->toBe(60);

    bbbSeed(2);
    $svc->setOn(true);
    $html = (string) test()->get('/')->getContent();
    expect($html)->toContain('--mh:60"')
        ->and($html)->toContain('@media (max-width:599px){.kbbb{height:calc(var(--mh,60) * 1vh)}@supports (height:1svh){.kbbb{height:calc(var(--mh,60) * 1svh)}}}');

    bbbOwner('support');
    test()->postJson('/admin-api/banners/brand/switch', ['mobile_height' => 50])->assertForbidden();

    bbbOwner('owner');
    test()->postJson('/admin-api/banners/brand/switch', ['mobile_height' => 200])->assertStatus(422);
    test()->postJson('/admin-api/banners/brand/switch', ['mobile_height' => '50;x'])->assertStatus(422);
    test()->postJson('/admin-api/banners/brand/switch', ['mobile_height' => 50])->assertOk()->assertJsonPath('mobile_height', 50)->assertJsonPath('on', true);
    test()->getJson('/admin-api/banners/brand')->assertJsonPath('mobile_height', 50);

    \App\Models\Setting::flushMap();
    expect((string) test()->get('/')->getContent())->toContain('--mh:50"');

    // A damaged stored value reads as the default, never reaches the page.
    app(\App\Services\SettingsService::class)->set(BrandBanners::MOBILE_HEIGHT, '9;background:red');
    expect(app(BrandBanners::class)->mobileHeight())->toBe(60);
});

it('starts each visit on a random banner, then follows the owner\'s order, and he can switch it off', function () {
    /*
     * The owner: "the banners should load random upon each refresh / page visits. i want give different
     * experience to the visitors." ON by default because he asked. MUTATION: drop the rotation in
     * BrandBanners::forHome() and every visit opens on "Mist 1", so the first set below has one member.
     */
    bbbSeed(5);
    $svc = app(BrandBanners::class);
    $svc->setOn(true);
    expect($svc->randomStart())->toBeTrue();

    $firsts = [];
    foreach (range(1, 40) as $_) {
        $slides = $svc->forHome()[1];
        $titles = array_map(fn ($c) => (int) substr((string) $c['title'], 5), $slides);
        // Always all five, in the owner's circular order from wherever it starts.
        $at = $titles[0];
        expect($titles)->toBe(array_map(fn ($k) => (($at - 1 + $k) % 5) + 1, range(0, 4)));
        $firsts[$at] = true;
    }
    expect(count($firsts))->toBeGreaterThan(2);

    // The picture shown first is the one fetched at high priority, on every visit.
    $html = (string) test()->get('/')->getContent();
    expect(substr_count($html, 'fetchpriority="high"'))->toBeGreaterThanOrEqual(1);

    bbbOwner('editor');
    test()->getJson('/admin-api/banners/brand')->assertJsonPath('random', true);
    test()->postJson('/admin-api/banners/brand/switch', ['random' => 'x'])->assertStatus(422);
    test()->postJson('/admin-api/banners/brand/switch', ['random' => false])->assertOk()->assertJsonPath('random', false);

    foreach (range(1, 10) as $_) {
        expect((string) $svc->forHome()[1][0]['title'])->toBe('Mist 1');
    }
});

it('reorders by drag and drop and by a typed position, all through one saved order', function () {
    // The owner, 17 Dec: "allow me to drag n drop the positions, and also input
    // position number too". Behaviour measured in Chromium; this pins the wiring.
    $js = (string) file_get_contents(resource_path('views/admin/partials/brand-banners-panel.blade.php'));

    expect($js)->toContain('draggable="true"')
        ->and($js)->toContain('data-pos')
        ->and(substr_count($js, "api('/order', 'POST'"))->toBe(1)
        ->and(substr_count($js, 'move('))->toBeGreaterThanOrEqual(4);

    $ids = bbbSeed(3);
    bbbOwner('owner');
    test()->postJson('/admin-api/banners/brand/order', ['ids' => [$ids[2], $ids[0], $ids[1]]])->assertOk();
    expect(BrandBanner::orderBy('position')->pluck('id')->all())->toBe([$ids[2], $ids[0], $ids[1]]);
});

it('shows the VT hair serum with its whole white brush, not cropped under the cap', function () {
    // The defect (owner, 17 Dec 2026): the first cut-out lost most of the white
    // bristles with the white background, so the banner showed a teal cap with a
    // few stray pins. Count the separate bristles crossing one row under the cap:
    // the old picture has 6, the real brush has more than a dozen.
    $count = function (string $file): int {
        $im = imagecreatefromwebp(resource_path('brand-banners/'.$file));
        $runs = 0;
        $in = false;

        $y = (int) round(imagesy($im) * .935); // just under the cap, the same spot on either picture

        foreach (range(0, imagesx($im) - 1) as $x) {
            $alpha = (imagecolorat($im, $x, $y) >> 24) & 0x7F; // 0 opaque .. 127 clear
            $solid = $alpha < 64;
            $runs += $solid && ! $in ? 1 : 0;
            $in = $solid;
        }

        return $runs;
    };

    $seed = collect(json_decode(file_get_contents(resource_path('brand-banners/seed.json')), true))
        ->firstWhere('slug', 'vt-pdrn-reedle-shot-brush-hair-serum');

    expect($seed['image'])->toBe('p-vt-hair-2.webp')
        ->and([$seed['image_w'], $seed['image_h']])->toBe(array_slice(getimagesize(resource_path('brand-banners/p-vt-hair-2.webp')), 0, 2))
        ->and($count('p-vt-hair.webp'))->toBeLessThan(8)
        ->and($count('p-vt-hair-2.webp'))->toBeGreaterThanOrEqual(12);

    // And a banner still on the old picture is switched to the new one by the migration.
    $m = require database_path('migrations/2028_03_17_090000_brand_banner_vt_brushes.php');
    $ids = bbbSeed(1, ['image' => 'uploads/brand-banners/p-vt-hair.webp']);
    $mine = [BrandBanner::query()->find($ids[0])->replicate()->fill(['image' => 'uploads/brand-banners/owner-chose-this.webp', 'position' => 2])->saveOrFail() ? BrandBanner::query()->max('id') : 0];
    $m->up();
    expect(BrandBanner::query()->whereKey($ids[0])->first(['image', 'image_h'])->toArray())->toBe(['image' => 'uploads/brand-banners/p-vt-hair-2.webp', 'image_h' => 1131])
        ->and(BrandBanner::query()->whereKey($mine[0])->value('image'))->toBe('uploads/brand-banners/owner-chose-this.webp');
});
