<?php

declare(strict_types=1);

/**
 * Free gifts -> Ranges & gifts: a gift moves up or down inside its box (Lane GRD).
 *
 * The owner, 3 December 2026: "on gifts page on backend, the gifts product
 * should move up and down, i mean changing the positions inside the boxes."
 * Before this there was no way to reorder: the only order was the order the
 * gifts had been picked in, and the shop listed (and, with criteria, GAVE)
 * them in that order. Each case says what the defect looks like on the shop
 * and carries a mutation note.
 */

use App\Models\AdminUser;
use App\Models\Product;
use App\Models\Setting;
use App\Services\FreeGifts;
use App\Services\SettingsService;
use App\Support\AdminCapabilities;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\OwnerAppRoutes as OA;

beforeEach(function () {
    DB::table('free_gift_ranges')->delete();
    app(FreeGifts::class)->compile();
});

function grdAdmin(string $role = 'owner'): AdminUser
{
    return AdminUser::create(['name' => 'GRD ' . $role, 'email' => 'grd-' . $role . '-' . uniqid() . '@example.test', 'password' => 'password-long-enough', 'role' => $role]);
}

function grdProduct(string $name): Product
{
    return Product::create([
        'slug' => Str::slug($name) . '-' . Str::random(6), 'name' => $name, 'status' => 'publish', 'is_visible' => true,
        'price' => 2500, 'stock_status' => 'instock', 'manage_stock' => false,
    ]);
}

/**
 * One range with gifts [[Product, kind, role], ...] stored in that order, and its compiled copy.
 * Sorts are 10, 20, 30... on purpose: a move renumbers, it does not assume 0..n-1.
 */
function grdRange(array $gifts, ?array $needs = null): int
{
    $id = DB::table('free_gift_ranges')->insertGetId([
        'min_fils' => 0, 'max_fils' => null, 'label_en' => 'Gifts', 'label_ar' => 'هدايا', 'sort' => 0, 'enabled' => true,
        'need_mask' => $needs['mask'] ?? null, 'need_mini' => $needs['mini'] ?? null, 'need_full' => $needs['full'] ?? null,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    foreach ($gifts as $i => [$product, $kind, $role]) {
        DB::table('free_gift_range_items')->insert(['range_id' => $id, 'product_id' => $product->id, 'quantity' => 1,
            'kind' => $kind, 'role' => $role, 'sort' => ($i + 1) * 10]);
    }
    app(FreeGifts::class)->compile();

    return $id;
}

/** Product names in stored order. */
function grdStored(int $id): array
{
    return DB::table('free_gift_range_items')->join('products', 'products.id', '=', 'free_gift_range_items.product_id')
        ->where('range_id', $id)->orderBy('free_gift_range_items.sort')->orderBy('free_gift_range_items.id')->pluck('products.name')->all();
}

/** What the shop's gift box lists for the range, in its order (FreeGifts::linesFor over the compiled copy). */
function grdShop(): array
{
    SettingsService::forgetMemo();
    Setting::flushMap();
    request()->attributes->replace([]);
    $fg = app(FreeGifts::class);

    return array_map(static fn (array $l) => $l['product']->name, $fg->linesFor($fg->ranges()[0]));
}

function grdMove(int $id, int $at, string $dir, Product $p, ?AdminUser $as = null, ?string $revision = null): \Illuminate\Testing\TestResponse
{
    $rev = $revision ?? test()->actingAs($as ?? grdAdmin(), 'admin')->getJson('/admin-api/free-gifts')->json('revision');

    return test()->actingAs($as ?? grdAdmin(), 'admin')->postJson('/admin-api/free-gifts/ranges/' . $id . '/move',
        ['at' => $at, 'dir' => $dir, 'product_id' => $p->id, 'variant_id' => null, 'revision' => $rev]);
}

it('moves a gift one place inside its box, stepping over other boxes, and the shop lists the new order', function () {
    // DEFECT: the owner's arrows did nothing on the shop -- the cart's gift box
    // kept listing the gifts in the order they were first picked.
    // MUTATION: drop the `sort` write in FreeGiftsController::move() (or the
    // ->orderBy('sort') in FreeGifts::compile()) -- the shop order below is red.
    [$a, $b, $m, $c] = [grdProduct('Full A'), grdProduct('Full B'), grdProduct('Mask M'), grdProduct('Full C')];
    $id = grdRange([[$a, 'full', 'primary'], [$m, 'mask', 'primary'], [$b, 'full', 'primary'], [$c, 'full', 'primary']]);

    // Default order = the order already stored: nothing moves until he moves it.
    expect(grdShop())->toBe(['Full A', 'Full B', 'Full C', 'Mask M']);

    // Full C up: it swaps with Full B (its box's neighbour), Mask M stays where it is.
    $d = grdMove($id, 3, 'up', $c)->assertOk()->json();
    expect(grdStored($id))->toBe(['Full A', 'Mask M', 'Full C', 'Full B'])
        ->and(DB::table('free_gift_range_items')->where('range_id', $id)->orderBy('sort')->pluck('sort')->all())->toBe([0, 1, 2, 3])
        ->and(grdShop())->toBe(['Full A', 'Full C', 'Full B', 'Mask M'])
        // The answer is the screen's whole payload, so both previews redraw from it.
        ->and(array_column($d['ranges'][0]['gifts'], 'product_id'))->toBe([$a->id, $m->id, $c->id, $b->id]);

    // Full A down: steps OVER Mask M (another box) and swaps with Full C.
    grdMove($id, 0, 'down', $a)->assertOk();
    expect(grdStored($id))->toBe(['Full C', 'Mask M', 'Full A', 'Full B'])
        ->and(grdShop())->toBe(['Full C', 'Full A', 'Full B', 'Mask M']);
});

it('with criteria, the gift moved up is the one given first', function () {
    // DEFECT: a box holds three masks and the criteria give one; moving the
    // third to the top must make IT the mask a shopper receives.
    // MUTATION: in move(), swap with $at+1 regardless of box -- the swap lands
    // on another box and the mask given is unchanged. RED.
    [$m1, $m2, $f, $m3] = [grdProduct('Mask 1'), grdProduct('Mask 2'), grdProduct('Full F'), grdProduct('Mask 3')];
    $id = grdRange([[$m1, 'mask', 'primary'], [$m2, 'mask', 'primary'], [$f, 'full', 'primary'], [$m3, 'mask', 'primary']], ['mask' => 1, 'mini' => 0, 'full' => 1]);

    expect(grdShop())->toBe(['Full F', 'Mask 1']);
    grdMove($id, 3, 'up', $m3)->assertOk();
    grdMove($id, 1, 'up', $m3)->assertOk();
    expect(grdStored($id))->toBe(['Mask 3', 'Mask 1', 'Full F', 'Mask 2'])
        ->and(grdShop())->toBe(['Full F', 'Mask 3']);
});

it('refuses a move off the end of a box, of a backup, from an old list or with no revision, and writes nothing', function () {
    // DEFECT: a move made from a screen that is out of date moves the WRONG
    // gift (the index points at another row now). MUTATION: drop the
    // product_id check in move() -- the "names another product" case is 200.
    [$a, $b, $k] = [grdProduct('Full A'), grdProduct('Full B'), grdProduct('Backup K')];
    $id = grdRange([[$a, 'full', 'primary'], [$b, 'full', 'primary'], [$k, 'full', 'backup']]);
    $before = DB::table('free_gift_range_items')->orderBy('id')->get()->toJson();

    grdMove($id, 0, 'up', $a)->assertStatus(422);
    grdMove($id, 1, 'down', $b)->assertStatus(422);          // the backup below is another box
    grdMove($id, 2, 'up', $k)->assertStatus(422);            // backups give most stock first
    expect(grdMove($id, 1, 'up', $a)->assertStatus(409)->json('code'))->toBe('stale');   // row 1 is Full B, not Full A
    grdMove($id, 1, 'up', $b, null, 'not-the-revision')->assertStatus(409);
    grdMove($id, 9, 'up', $b)->assertStatus(409);
    test()->actingAs(grdAdmin(), 'admin')->postJson('/admin-api/free-gifts/ranges/' . $id . '/move', ['at' => 1, 'dir' => 'up', 'product_id' => $b->id])->assertStatus(422);
    test()->actingAs(grdAdmin(), 'admin')->postJson('/admin-api/free-gifts/ranges/' . $id . '/move', ['at' => 1, 'dir' => 'left', 'product_id' => $b->id, 'revision' => 'x'])->assertStatus(422);
    grdMove($id + 999, 1, 'up', $b)->assertNotFound();

    expect(DB::table('free_gift_range_items')->orderBy('id')->get()->toJson())->toBe($before);
});

it('fails closed: no session is 401, a role without freegifts.manage is 403, and nothing moves', function () {
    // MUTATION: map POST admin-api/free-gifts/** to freegifts.view -- support's move is 200. RED.
    [$a, $b] = [grdProduct('Full A'), grdProduct('Full B')];
    $id = grdRange([[$a, 'full', 'primary'], [$b, 'full', 'primary']]);

    expect(AdminCapabilities::forPath('POST', 'admin-api/free-gifts/ranges/' . $id . '/move'))->toBe('freegifts.manage');
    test()->postJson('/admin-api/free-gifts/ranges/' . $id . '/move', ['at' => 1, 'dir' => 'up', 'product_id' => $b->id, 'revision' => 'x'])->assertStatus(401);
    $rev = test()->actingAs(grdAdmin(), 'admin')->getJson('/admin-api/free-gifts')->json('revision');
    grdMove($id, 1, 'up', $b, grdAdmin('support'), $rev)->assertForbidden();

    expect(grdStored($id))->toBe(['Full A', 'Full B']);
});

it('moves from the owner app through the console\'s own move(), with the phone\'s allowlisted answer', function () {
    // DEFECT: the phone's arrows reorder only the screen. MUTATION: point
    // GiftsController::move at saveRange -- the 422 below is red.
    OA::wire($this->app);
    \Illuminate\Support\Facades\RateLimiter::clear('owner-app-pin:127.0.0.1');
    \Illuminate\Support\Facades\RateLimiter::clear('owner-app-enrol:127.0.0.1');
    $owner = OA::admin();
    OA::member($owner);
    [$c, $k] = OA::enrol($this);

    [$a, $b] = [grdProduct('Full A'), grdProduct('Full B')];
    $id = grdRange([[$a, 'full', 'primary'], [$b, 'full', 'primary']]);
    $rev = OA::get($this, 'gifts', $c)->assertOk()->json('revision');

    $d = OA::post($this, 'gifts/ranges/' . $id . '/move', ['at' => 1, 'dir' => 'up', 'product_id' => $b->id, 'revision' => $rev, 'sort' => 99], $c, $k)->assertOk()->json();
    expect(grdStored($id))->toBe(['Full B', 'Full A'])
        ->and(array_column($d['ranges'][0]['gifts'], 'product_id'))->toBe([$b->id, $a->id])
        ->and(array_keys($d))->toBe(['ok', 'mode', 'testers', 'revision', 'low_stock', 'max_qty', 'max_need', 'can_manage', 'gaps', 'checklist', 'gift_only_products', 'ranges'])
        ->and(grdShop())->toBe(['Full B', 'Full A']);

    // The old revision is stale now: the phone is told, nothing moves.
    expect(OA::post($this, 'gifts/ranges/' . $id . '/move', ['at' => 1, 'dir' => 'up', 'product_id' => $a->id, 'revision' => $rev], $c, $k)->assertStatus(409)->json('code'))->toBe('stale');
    expect(OA::post($this, 'gifts/ranges/' . $id . '/move', ['at' => 0, 'dir' => 'up', 'product_id' => $b->id, 'revision' => $d['revision']], $c, $k)->assertStatus(422)->json('ok'))->toBeFalse();

    // A member without freegifts.manage is refused before the console is asked.
    OA::member(OA::admin('support', 'sue-grd@example.com', 'Support'));
    [$c2, $k2] = OA::enrol($this, 'sue-grd@example.com');
    expect(OA::post($this, 'gifts/ranges/' . $id . '/move', ['at' => 1, 'dir' => 'up', 'product_id' => $a->id, 'revision' => $d['revision']], $c2, $k2)->assertForbidden()->json('capability'))->toBe('freegifts.manage');
    expect(grdStored($id))->toBe(['Full B', 'Full A']);
});

it('draws the arrows on both screens, one request per move, and a preview in the shop\'s order', function () {
    // DEFECT (preview): the console's preview listed masks before full size
    // while the shop lists full size first, so a move looked wrong in the box
    // the owner checks. MUTATION: drop fullFirst() from simulate() -- red.
    $desk = (string) file_get_contents(resource_path('views/admin/partials/free-gifts-screen.blade.php'));
    $app = (string) file_get_contents(resource_path('js/owner-app/gifts.js'));
    $routes = (string) file_get_contents(base_path('routes/free-gifts-admin.php'));
    $oa = (string) file_get_contents(base_path('routes/owner-app.php'));

    expect(substr_count($routes, "Route::post('/ranges/{id}/move', [FreeGiftsController::class, 'move'])"))->toBe(1)
        ->and(substr_count($oa, "GiftsController::class, 'move']"))->toBe(1)
        ->and(substr_count((string) file_get_contents(base_path('routes/web.php')), "require __DIR__.'/free-gifts-admin.php';"))->toBe(1)
        // The console: arrows on main rows only, one POST per click, the shop's order in the preview.
        ->and($desk)->toContain("api('POST', '/ranges/' + id + '/move', { at: gi, dir: dir, product_id: g.product_id")
        ->and($desk)->toContain('var mv = ro || bkRow || id == null ? null')
        ->and($desk)->toContain('return fullFirst(out);')
        ->and(substr_count($desk, 'box.appendChild(giftRow(x, g, gi, ro, id));'))->toBe(1)
        ->and(substr_count($desk, 'bk.appendChild(giftRow(x, g, gi, ro));'))->toBe(1)
        // The phone: the same move, the same rule.
        ->and($app)->toContain("api('POST', 'gifts/ranges/' + cur + '/move', { at: i, dir, product_id: g.product_id")
        ->and($app)->toContain("main.map(([g, i]) => giftRow(g, i, ro, x))")
        ->and($app)->toContain("bk.map(([g, i]) => giftRow(g, i, ro))");

    // No timer, no layout measuring, added by this or anything else.
    foreach ([$desk, $app] as $js) {
        expect($js)->not->toContain('getBoundingClientRect')->not->toContain('offsetHeight')->not->toContain('setInterval');
    }

    // Route is in the compiled table and maps to the method.
    $route = app('router')->getRoutes()->match(\Illuminate\Http\Request::create('/admin-api/free-gifts/ranges/5/move', 'POST'));
    expect($route->getActionMethod())->toBe('move');
});
