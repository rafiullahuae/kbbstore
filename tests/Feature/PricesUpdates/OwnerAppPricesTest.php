<?php

/**
 * Prices Updates on the owner app (Lane PRICES): the phone screen answers only to prices.view / prices.manage,
 * starts a check through the same lock as the console, and changes prices through the same service.
 */

use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\OwnerAppRoutes as OA;

beforeEach(function () {
    OA::wire($this->app);
    \Illuminate\Support\Facades\RateLimiter::clear('owner-app-pin:127.0.0.1');
    \Illuminate\Support\Facades\RateLimiter::clear('owner-app-enrol:127.0.0.1');
    \App\Services\PriceWatch\CheckRunner::$pause = 0;
    DB::table('price_watch_scope')->delete();
    $this->owner = OA::admin();
    OA::member($this->owner);
});

function oapWatched(): Product
{
    $b = \App\Models\Brand::create(['name' => 'Oapb', 'slug' => 'oapb-'.Str::random(4)]);
    DB::table('price_watch_scope')->insert(['kind' => 'brand', 'ref_id' => $b->id, 'created_at' => now(), 'updated_at' => now()]);

    return Product::create(['slug' => 'oap-'.Str::random(5), 'name' => 'Oap Toner', 'brand_id' => $b->id, 'price' => 10000, 'status' => 'publish', 'is_visible' => 1, 'stock_status' => 'instock', 'type' => 'simple']);
}

it('fails closed: a role without prices.view / prices.manage is refused and nothing changes', function () {
    // DEFECT: a phone screen skipping the console's capability lets any enrolled member reprice the shop.
    // MUTATION: drop refuse() in PricesController::actions and support's POST is 200 with the price changed.
    $p = oapWatched();
    OA::member(OA::admin('support', 'sue@example.com', 'Sue'));
    [$c, $k] = OA::enrol($this, 'sue@example.com');
    expect(OA::get($this, 'prices', $c)->assertForbidden()->json('capability'))->toBe('prices.view');
    OA::get($this, 'prices/status', $c)->assertForbidden();
    expect(OA::post($this, 'prices/actions', ['op' => 'increase', 'mode' => 'pct', 'value' => 10, 'ids' => [$p->id]], $c, $k)->assertForbidden()->json('capability'))->toBe('prices.manage');
    OA::post($this, 'prices/run', [], $c, $k)->assertForbidden();
    expect(OA::get($this, 'state', $c)->json('me.can.prices'))->toBeFalse()
        ->and((int) Product::find($p->id)->price)->toBe(10000)
        ->and(DB::table('price_watch_checks')->count())->toBe(0);
});

it('lets the owner read, start one check (a second is refused), change a price and undo it', function () {
    $p = oapWatched();
    [$c, $k] = OA::enrol($this);
    $d = OA::get($this, 'prices', $c)->assertOk()->json();
    expect($d['can_manage'])->toBeTrue()->and($d['products'][0]['id'])->toBe($p->id)
        ->and(array_keys($d['products'][0]))->not->toContain('sku')
        ->and(OA::get($this, 'state', $c)->json('me.can'))->toMatchArray(['prices' => true, 'prices_edit' => true]);

    DB::table('price_watch_checks')->insert(['trigger' => 'manual', 'status' => 'running', 'total' => 1, 'processed' => 0, 'heartbeat_at' => now(), 'started_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    expect(OA::post($this, 'prices/run', [], $c, $k)->assertStatus(409)->json('message'))->toContain('A check is already running');
    expect(OA::get($this, 'prices/status', $c)->assertOk()->json('active.percent'))->toBe(0);

    $r = OA::post($this, 'prices/actions', ['op' => 'increase', 'mode' => 'aed', 'value' => 9, 'ids' => [$p->id]], $c, $k)->assertOk()->json();
    expect((int) Product::find($p->id)->price)->toBe(10900);
    OA::post($this, 'prices/actions/'.$r['batch'].'/undo', [], $c, $k)->assertOk();
    expect((int) Product::find($p->id)->price)->toBe(10000);
});

it('stops the phone poll when the screen is left, and draws the bar from data-sx, not inline style', function () {
    $js = file_get_contents(resource_path('js/owner-app/prices.js'));
    $main = file_get_contents(resource_path('js/owner-app/owner-app.js'));
    expect($js)->toContain("if (!P.d || !P.d.checks.active || !onScreen('prices')) return;")
        ->and($js)->toContain('P.timer = setTimeout(poll, 2000)')
        ->and($js)->not->toContain('setInterval')
        ->and($js)->not->toContain('getBoundingClientRect')
        ->and($js)->toContain('data-sx=')
        ->and(substr_count($main, "if (route.name !== 'prices') leavePrices();"))->toBe(1);
});
