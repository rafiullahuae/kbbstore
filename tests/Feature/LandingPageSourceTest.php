<?php

declare(strict_types=1);

/*
 * (Lane OLP) The page a visitor LANDED on, beside the Source chip.
 *
 * The owner, 3 December 2026: "if order is organic google, then the system must show the first landing page
 * anywhere, like on cart page, on order page etc. so we can be clear that what's coming organic of ours
 * products/pages in google."
 *
 * The order already carried it (orders.src_attr, Lane AN); it was printed only on the console's order screen, as
 * text, and never on a list, a cart or the owner app. The cart carried no source at all. Each case below says what
 * the defect looked like and how to break the code to watch it go red.
 */

use App\Http\Controllers\OwnerApp\CartsController;
use App\Models\AdminUser;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Product;
use App\Services\Analytics\Attribution;
use App\Services\Analytics\Landing;
use App\Services\CartService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\OrdersAdminRoutes;
use Tests\Support\OwnerAppRoutes as OA;

/** The session touches a shopper from Google search carries, landing on $path. */
function olpTouches(string $ch = 'google', string $path = '/product/anua-heartleaf-77-soothing-toner/'): array
{
    return ['f' => Attribution::touch($ch, 'google', '', '', '', $path, Attribution::dayNumber()), 'l' => $ch === 'direct' ? null : Attribution::touch($ch, 'google', '', '', '', $path, Attribution::dayNumber())];
}

/** src_attr as Attribution::columns() writes it onto an order. */
function olpAttr(string $ch = 'google', string $path = '/product/anua-heartleaf-77-soothing-toner/'): string
{
    return Attribution::columns(olpTouches($ch, $path))['src_attr'];
}

function olpOrder(int $i, ?string $ch = 'google', string $path = '/product/anua-toner/'): Order
{
    $o = Order::query()->create(['order_number' => (string) (61000 + $i), 'email' => 'olp'.$i.'@example.com', 'status' => 'processing',
        'total' => 11000, 'subtotal' => 11000, 'currency' => 'AED', 'payment_method' => 'cod', 'billing_address' => ['first_name' => 'O', 'last_name' => (string) $i]]);
    if ($ch !== null) {
        DB::table('orders')->where('id', $o->id)->update(['src_channel' => $ch, 'src_campaign' => null, 'src_attr' => olpAttr($ch, $path)]);
    }

    return $o;
}

/** $n tracked carts, each with a source and a landing page; every third bought. */
function olpCarts(int $n, int $from = 1): void
{
    $p = Product::query()->create(['slug' => 'olp-'.uniqid(), 'name' => 'Heartleaf Toner', 'price' => 5500, 'stock_status' => 'instock']);
    for ($i = $from; $i < $from + $n; $i++) {
        $cart = Cart::create(['token' => (string) Str::uuid(), 'currency' => 'AED', 'status' => 'active', 'last_activity_at' => now()]);
        $cart->items()->create(['product_id' => $p->id, 'quantity' => 1, 'unit_price' => 5500]);
        $set = ['ct_ip' => '94.201.'.($i % 250).'.9', 'ct_net' => '94.201.'.($i % 250).'.0/24', 'ct_country' => 'AE', 'ct_ua' => 'Mozilla/5.0',
            'ct_value' => 5500, 'ct_added' => 1, 'ct_first_at' => now()->subMinutes(30 + $i), 'ct_last_at' => now()->subMinutes($i),
            'ct_src' => 'google', 'ct_land' => '/product/toner-'.$i.'/'];
        if ($i % 3 === 0) {
            $set['ct_order_id'] = olpOrder($i)->id;
        }
        DB::table('carts')->where('id', $cart->id)->update($set);
    }
}

function olpAdmin(): AdminUser
{
    return AdminUser::create(['name' => 'OLP', 'email' => 'olp-'.uniqid().'@example.test', 'password' => 'password-long-enough', 'role' => 'owner']);
}

/** A shopper's browser posting to the cart, with $touches in its session (what the analytics beacon wrote). */
function olpAdd(int $productId, ?array $touches, ?string $token = null)
{
    app()->forgetScopedInstances();
    foreach (app('router')->getRoutes()->getRoutes() as $route) {
        if (str_contains($route->uri(), 'cart')) {
            $route->controller = null;
        }
    }
    test()->flushHeaders();

    $t = test()->withCredentials()->withServerVariables(['REMOTE_ADDR' => '94.200.77.1'])
        ->withHeaders(['User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 Safari/604.1', 'X-KBB-Hm' => '6400'])
        ->withoutMiddleware(\Illuminate\Cookie\Middleware\EncryptCookies::class)
        ->withUnencryptedCookie(CartService::COOKIE, $token ?? 'fresh-'.uniqid());

    // A new browser: the test client's session outlives a request, a real one does not.
    test()->flushSession();
    if ($touches !== null) {
        $t = $t->withSession([Attribution::KEY => $touches]);
    }

    return $t->postJson('/api/cart/add', ['product_id' => $productId, 'quantity' => 1]);
}

/* ── what may become a link ─────────────────────────────────────────────── */

it('links only a same-site path, and labels it short and readable', function () {
    // DEFECT this guards: Tracker::path() keeps a path's printable characters, backslash and quotes included, and a
    // browser reads "/\evil.com" as "//evil.com" -- another site, one tap from the owner's order screen. MUTATION:
    // drop the (?![/\\]) look-ahead in Landing::SAFE and "//evil.com/" is linked (the second line is red); a backslash is outside the character class besides.
    expect(Landing::out('/\\evil.com'))->toBeNull()
        ->and(Landing::out('//evil.com/'))->toBeNull()
        ->and(Landing::out('/a"onmouseover="x'))->toBeNull()
        ->and(Landing::out('/<script>/'))->toBeNull()
        ->and(Landing::out('https://evil.com/'))->toBeNull()
        ->and(Landing::out('javascript:alert(1)'))->toBeNull()
        ->and(Landing::out(''))->toBeNull()
        ->and(Landing::out(null))->toBeNull()
        ->and(Landing::out('/'.str_repeat('a', 191)))->toBeNull();

    $l = Landing::out('/product/anua-heartleaf-77-soothing-toner-250ml-big-size/');
    expect(array_keys($l))->toBe(['path', 'label', 'href'])
        ->and($l['href'])->toBe('/product/anua-heartleaf-77-soothing-toner-250ml-big-size/')
        ->and(mb_strlen($l['label']))->toBe(Landing::LABEL_MAX)
        ->and($l['label'])->toStartWith('/product/anua-heartleaf')->toEndWith('…/');

    // An Arabic slug reads as Arabic, not as percent signs.
    expect(Landing::out('/ar/'.rawurlencode('تونر').'/')['label'])->toBe('/ar/تونر/')
        ->and(Landing::label('/a%0Ab/'))->toBe('/ab/');
});

it('names the page of the visit the chip names: the last non-direct touch, else the first', function () {
    // DEFECT: "Google Organic" beside the page an earlier Instagram visit opened. MUTATION: read $j['first'] first in
    // Landing::fromAttr() and the first line is red.
    $attr = json_encode(['first' => ['ch' => 'instagram', 'p' => '/sale/'], 'last' => ['ch' => 'google', 'p' => '/product/x/'], 'days' => 2]);
    expect(Landing::fromAttr($attr))->toBe('/product/x/')
        ->and(Landing::fromAttr(json_encode(['first' => ['ch' => 'direct', 'p' => '/'], 'last' => null])))->toBe('/')
        ->and(Landing::fromAttr(null))->toBeNull()
        ->and(Landing::fromAttr('not json'))->toBeNull()
        ->and(Attribution::panel('google', null, $attr)['landing']['path'])->toBe('/product/x/')
        ->and(Attribution::panel(null, null, null)['landing'])->toBeNull();
});

/* ── carried onto the cart ──────────────────────────────────────────────── */

it('writes the source and the landing page onto the cart at its first tracked add, and nothing without touches', function () {
    // DEFECT: the cart screens could not say a basket came from Google, nor which page it landed on -- carts had no
    // source at all. MUTATION: delete the "(Lane OLP)" block in CartTracker::stage() and ct_src stays null.
    $p = Product::create(['slug' => 'olp-p-'.uniqid(), 'name' => 'Toner', 'status' => 'publish', 'is_visible' => true, 'price' => 5500, 'stock_status' => 'instock']);

    olpAdd($p->id, olpTouches('google', '/product/anua-toner/'))->assertOk();
    $cart = Cart::query()->latest('id')->firstOrFail();
    expect($cart->ct_src)->toBe('google')->and($cart->ct_land)->toBe('/product/anua-toner/')->and($cart->ct_cmp)->toBeNull();

    // A later visit from somewhere else does not rewrite where the basket started.
    olpAdd($p->id, olpTouches('tiktok', '/sale/'), $cart->token)->assertOk();
    expect($cart->fresh()->ct_src)->toBe('google')->and($cart->fresh()->ct_land)->toBe('/product/anua-toner/');

    // No touches in the session (no script, a bot): nothing recorded, and the add still works.
    olpAdd($p->id, null)->assertOk();
    $bare = Cart::query()->latest('id')->firstOrFail();
    expect($bare->id)->not->toBe($cart->id)->and($bare->ct_src)->toBeNull()->and($bare->ct_land)->toBeNull();
});

/* ── shown on the cart screens ──────────────────────────────────────────── */

it('shows the source and landing page on the console carts list and cart page; an old cart shows nothing', function () {
    // DEFECT: the console's Cart Tracking had no source line. MUTATION: drop "+ self::source($r, $order)" in
    // CartTrackingReport::present() and every expectation on `landing` is red.
    olpCarts(3);
    $old = Cart::create(['token' => (string) Str::uuid(), 'currency' => 'AED', 'status' => 'active', 'last_activity_at' => now()]);
    DB::table('carts')->where('id', $old->id)->update(['ct_first_at' => now()->subMinutes(5), 'ct_last_at' => now(), 'ct_value' => 100]);
    // Bought before carts carried a source: the order's own is shown.
    $bought = Cart::create(['token' => (string) Str::uuid(), 'currency' => 'AED', 'status' => 'converted', 'last_activity_at' => now()]);
    DB::table('carts')->where('id', $bought->id)->update(['ct_first_at' => now()->subMinutes(5), 'ct_last_at' => now(), 'ct_value' => 100,
        'ct_order_id' => olpOrder(900, 'google', '/brand/anua/')->id]);

    $as = test()->actingAs(olpAdmin(), 'admin');
    $rows = collect($as->getJson('/admin-api/cart-tracking?period=all')->assertOk()->json('rows'))->keyBy('id');

    $one = $rows->first(fn ($r) => ($r['landing']['path'] ?? '') === '/product/toner-1/');
    expect($one['source'])->toBe('Google Organic')->and($one['landing']['label'])->toBe('/product/toner-1/')
        ->and($rows[$old->id]['source'])->toBeNull()->and($rows[$old->id]['landing'])->toBeNull()
        ->and($rows[$bought->id]['source'])->toBe('Google Organic')->and($rows[$bought->id]['landing']['path'])->toBe('/brand/anua/');

    // The order's raw touches never leave: only {path, label, href}.
    expect(json_encode($rows->all()))->not->toContain('src_attr')->not->toContain('"p":');

    $page = $as->getJson('/admin-api/cart-tracking/carts/'.$bought->id)->assertOk()->json();
    expect($page['landing']['path'])->toBe('/brand/anua/');
});

it('shows them on the owner app carts screen, allowlisted', function () {
    // MUTATION: drop 'landing' from CartsController::row() and the key list and the path are red.
    OA::wire(app());
    \Illuminate\Support\Facades\RateLimiter::clear('owner-app-pin:127.0.0.1');
    $owner = OA::admin();
    OA::member($owner);
    olpCarts(3);
    [$c] = OA::enrol(test());
    $rows = OA::get(test(), 'carts?period=all', $c)->assertOk()->json('rows');

    foreach ($rows as $r) {
        expect(array_keys($r))->toBe(CartsController::ROW_KEYS)
            ->and(array_keys($r['landing']))->toBe(['path', 'label', 'href'])
            ->and($r['source'])->toBe('Google Organic');
    }
    // A damaged path never becomes a link, even if it reached the row.
    expect(CartsController::landingOut(['path' => '/\\evil.com']))->toBeNull()
        ->and(CartsController::landingOut('x'))->toBeNull();
});

it('costs the console carts list the same queries for 3 carts as for 40', function () {
    // DEFECT: a read per row for the landing page. MUTATION: look the order's src_attr up per row in source().
    $as = test()->actingAs(olpAdmin(), 'admin');
    $count = function (int $n) use ($as): int {
        DB::table('cart_items')->delete();
        DB::table('carts')->delete();
        Order::query()->forceDelete();
        olpCarts($n);
        $as->getJson('/admin-api/cart-tracking?period=all')->assertOk();
        Cache::flush();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $rows = $as->getJson('/admin-api/cart-tracking?period=all')->assertOk()->json('rows');
        $q = count(DB::getQueryLog());
        DB::disableQueryLog();
        expect(collect($rows)->whereNotNull('landing')->count())->toBe($n);

        return $q;
    };

    expect($count(40))->toBe($count(3));
});

/* ── shown on the order screens ─────────────────────────────────────────── */

it('puts the landing page on the owner app order list and order page; an order with no source shows nothing', function () {
    // DEFECT: the owner app said "Google Organic" and nothing about which page Google sent them to. MUTATION: drop
    // 'o.src_attr' from OrdersController::index()'s select and the list's landing is null.
    OA::wire(app());
    \Illuminate\Support\Facades\RateLimiter::clear('owner-app-pin:127.0.0.1');
    $owner = OA::admin();
    OA::member($owner);
    $g = olpOrder(1, 'google', '/product/anua-toner/');
    $none = olpOrder(2, null);
    $bad = olpOrder(3, 'google', '/\\evil.com');
    [$c] = OA::enrol(test());

    $rows = collect(OA::get(test(), 'orders', $c)->assertOk()->json('orders'))->keyBy('id');
    expect($rows[$g->id]['source'])->toBe('Google Organic')
        ->and($rows[$g->id]['landing'])->toBe(['path' => '/product/anua-toner/', 'label' => '/product/anua-toner/', 'href' => '/product/anua-toner/'])
        ->and($rows[$none->id]['landing'])->toBeNull()
        ->and($rows[$bad->id]['landing'])->toBeNull();

    $d = OA::get(test(), 'orders/'.$g->id, $c)->assertOk()->json('order');
    expect($d['source'])->toBe('Google Organic')->and($d['landing']['path'])->toBe('/product/anua-toner/');
    $d = OA::get(test(), 'orders/'.$none->id, $c)->assertOk()->json('order');
    expect($d['source'])->toBeNull()->and($d['landing'])->toBeNull();
});

it('costs the owner app order list the same queries for 3 orders as for 40', function () {
    OA::wire(app());
    \Illuminate\Support\Facades\RateLimiter::clear('owner-app-pin:127.0.0.1');
    $owner = OA::admin();
    OA::member($owner);
    [$c] = OA::enrol(test());
    $count = function (int $n) use ($c): int {
        Order::query()->forceDelete();
        for ($i = 1; $i <= $n; $i++) {
            olpOrder($i, 'google', '/product/p-'.$i.'/');
        }
        OA::get(test(), 'orders', $c)->assertOk();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $rows = OA::get(test(), 'orders', $c)->assertOk()->json('orders');
        $q = count(DB::getQueryLog());
        DB::disableQueryLog();
        expect(collect($rows)->whereNotNull('landing')->count())->toBe(min($n, \App\Http\Controllers\OwnerApp\OrdersController::PER_PAGE));

        return $q;
    };

    expect($count(40))->toBe($count(3));
});

it('puts the landing page under the Source chip on the console orders list, at a flat query count', function () {
    // MUTATION: drop 'orders.src_attr' from OrdersApiController::rowQuery() and `landing` is null on every row.
    OrdersAdminRoutes::wire(app());
    test()->actingAs(olpAdmin(), 'admin');
    $count = function (int $n): int {
        Order::query()->forceDelete();
        for ($i = 1; $i <= $n; $i++) {
            olpOrder($i, $i === 1 ? null : 'google', '/product/p-'.$i.'/');
        }
        test()->getJson('/admin-api/orders-list')->assertOk();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $rows = collect(test()->getJson('/admin-api/orders-list?per_page=50')->assertOk()->json('orders'));
        $q = count(DB::getQueryLog());
        DB::disableQueryLog();
        expect($rows->whereNotNull('landing')->count())->toBe($n - 1)
            ->and($rows->firstWhere('order_number', '61001')['landing'] ?? null)->toBeNull()
            ->and($rows->firstWhere('order_number', '61002')['landing']['path'])->toBe('/product/p-2/');
        expect(json_encode($rows))->not->toContain('src_attr');

        return $q;
    };

    expect($count(40))->toBe($count(3));
});

/* ── the screens print it, escaped, and only as the server gave it ──────── */

it('draws it on every screen through the escaper, as a link only from the server-checked href', function () {
    // DEFECT: a screen that builds its own href from `path`, or prints the label raw. MUTATION: change any of these
    // lines to esc-free concatenation and the matching expectation is red.
    $admin = (string) file_get_contents(resource_path('views/admin/app.blade.php'));
    $carts = (string) file_get_contents(resource_path('views/admin/partials/cart-tracking-screen.blade.php'));
    $oa = (string) file_get_contents(resource_path('js/owner-app/orders.js'));
    $oc = (string) file_get_contents(resource_path('js/owner-app/carts.js'));

    expect($admin)->toContain("'<a class=\"ol-land\" href=\"' + sesc(o.landing.href) + '\" target=\"_blank\" rel=\"noopener\"")
        ->and($admin)->toContain("'<a class=\"od-land\" href=\"'+sesc(sv.landing.href)+'\" target=\"_blank\" rel=\"noopener\"")
        ->and($carts)->toContain("<a href=\"' + esc(r.landing.href) + '\" target=\"_blank\" rel=\"noopener\" data-stop")
        ->and(substr_count($carts, '+ srcHtml(r)'))->toBe(1)
        ->and($oa)->toContain("'<small class=\"lnd\" title=\"Landed on ' + esc(o.landing.path) + '\">' + esc(o.landing.label) + '</small>'")
        ->and($oa)->toContain("<a href=\"' + esc(o.landing.href) + '\" target=\"_blank\" rel=\"noopener\"")
        ->and(substr_count($oa, '+ srcCard(o)'))->toBe(1)
        ->and($oc)->toContain("<a href=\"' + esc(r.landing.href) + '\" target=\"_blank\" rel=\"noopener\"");
});
