<?php

declare(strict_types=1);

use App\Models\QuiqupConfig;
use App\Models\Shipment;
use App\Services\Quiqup\QuiqupSettings;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeQuiqupClient;
use Tests\Support\OwnerAppRoutes as OA;
use Tests\Support\QuiqupKit;
use Tests\Support\QuiqupRoutes;

/*
 * Owner, 19 Dec 2026, with order 57172 completed by Quiqup's webhook and showing only the green truck: "once
 * complete, there should be green tick icon beside the truck. and i also want such things in the owner app
 * too, along with schedule with quipup options too." Before this, Store -> Orders could not tell a delivered
 * booking from one still on the road, and the owner app showed nothing of Quiqup at all and could not book.
 */

beforeEach(function () {
    FakeQuiqupClient::install($this->app);
    QuiqupRoutes::wire($this->app);
    OA::wire($this->app);
    \Illuminate\Support\Facades\RateLimiter::clear('owner-app-pin:127.0.0.1');
    \Illuminate\Support\Facades\RateLimiter::clear('owner-app-enrol:127.0.0.1');
    QuiqupKit::configure('sandbox');
});

it('marks a delivered booking on Store -> Orders, and only that one', function () {
    $this->actingAs(QuiqupKit::admin('owner'), 'admin');
    $road = QuiqupKit::order();
    QuiqupKit::shipment($road, ['state' => 'in_transit']);
    $done = QuiqupKit::order(['status' => 'completed']);
    QuiqupKit::shipment($done, ['state' => 'delivery_complete']);
    $none = QuiqupKit::order();

    $rows = collect($this->getJson('/admin-api/orders-list')->assertOk()->json('orders'))->keyBy('id');

    expect($rows[$done->id])->toMatchArray(['qq' => true, 'qq_done' => true])
        ->and($rows[$road->id])->toMatchArray(['qq' => true, 'qq_done' => false])
        ->and($rows[$none->id])->toMatchArray(['qq' => false, 'qq_done' => false]);
    // MUTATION: drop "AND qd.state = 'delivery_complete'" from QQ_DONE and the order on the road gets the tick -- red.

    $blade = (string) file_get_contents(resource_path('views/admin/app.blade.php'));
    expect($blade)->toContain("on && o.qq_done === true ? '<span class=\"olqq on olqd\" style=\"margin-inline-start:4px\" title=\"Delivered by Quiqup\"");
});

it('shows the truck and the tick on the owner app list, and nothing while Quiqup is Off', function () {
    OA::member(OA::admin());
    $road = QuiqupKit::order();
    QuiqupKit::shipment($road, ['state' => 'in_transit']);
    $done = QuiqupKit::order(['status' => 'completed']);
    QuiqupKit::shipment($done, ['state' => 'delivery_complete']);
    $none = QuiqupKit::order();
    $refused = QuiqupKit::order();
    QuiqupKit::shipment($refused, ['active_key' => null, 'job' => 'failed', 'qq_id' => null]);
    [$c] = OA::enrol($this);

    $rows = collect(OA::get($this, 'orders', $c)->assertOk()->json('orders'))->keyBy('id');
    expect($rows[$done->id]['qq'])->toBe('done')
        ->and($rows[$road->id]['qq'])->toBe('on')
        ->and($rows[$none->id]['qq'])->toBe('none')
        ->and($rows[$refused->id]['qq'])->toBe('none');
    // MUTATION: drop "AND qs.active_key IS NOT NULL" from OrdersController::QQ_ST and the refused booking reads 'on' -- red.

    QuiqupConfig::query()->where('id', QuiqupSettings::OPTIONS_ROW)->update(['options' => array_replace(QuiqupSettings::defaults(), ['mode' => 'off'])]);
    $off = OA::get($this, 'orders', $c)->assertOk()->json('orders.0');
    expect($off['qq'])->toBeNull();
    expect(OA::get($this, 'orders/' . $done->id, $c)->assertOk()->json('order.quiqup'))->toBeNull();
    // MUTATION: drop the QuiqupController::on() guard in listing() and Off rows carry a grey truck -- red.

    $js = (string) file_get_contents(resource_path('js/owner-app/orders.js'));
    expect($js)->toContain("'\"><b>#' + esc(o.number) + qqIcons(o.qq)")
        ->and($js)->toContain("(st === 'done' ? QQ_TICK : '')");
});

it('costs the owner app list the same number of queries for 10 orders and for 25', function () {
    OA::member(OA::admin());
    [$c] = OA::enrol($this);
    $count = function (int $n) use ($c) {
        for ($i = 0; $i < $n; $i++) {
            $o = QuiqupKit::order();
            if ($i % 2) {
                QuiqupKit::shipment($o, ['state' => $i % 4 === 1 ? 'delivery_complete' : 'in_transit']);
            }
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        OA::get($this, 'orders', $c)->assertOk();
        $q = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $q;
    };

    $count(2);
    expect($count(10))->toBe($count(15));
    // MUTATION: look each row's shipment up in row() instead of the QQ_ST column and the second list costs more -- red.
});

it('shows the Delivery card on the order and books it from the app, through the admin\'s own Quiqup code', function () {
    OA::member(OA::admin());
    $order = QuiqupKit::order();
    [$c, $csrf] = OA::enrol($this);

    $card = OA::get($this, 'orders/' . $order->id, $c)->assertOk()->json('order.quiqup');
    expect($card)->toMatchArray(['can_ship' => true, 'shipment' => null]);

    $p = OA::post($this, 'orders/' . $order->id . '/quiqup/preview', [], $c, $csrf)->assertOk();
    expect($p->json('row.number'))->toBe($order->order_number)
        ->and($p->json('emirates'))->toContain('Al Ain')
        ->and($p->json('row'))->not->toHaveKey('cod_fils')->not->toHaveKey('products');

    $s = OA::post($this, 'orders/' . $order->id . '/quiqup/schedule', ['emirate' => 'Dubai', 'parcels' => 2, 'note' => 'Call first', 'ids' => [999999]], $c, $csrf)->assertOk();
    // Internal testing books only test orders: the admin's own rule reaches the app unchanged.
    expect($s->json('queued'))->toBeFalse()->and($s->json('blocks.0'))->toContain('only test orders');
    app(QuiqupSettings::class)->setTestOrder($order->id, true);

    $s = OA::post($this, 'orders/' . $order->id . '/quiqup/schedule', ['emirate' => 'Dubai', 'parcels' => 2, 'note' => 'Call first', 'ids' => [999999]], $c, $csrf)->assertOk();
    expect($s->json('queued'))->toBeTrue();
    // Only the order in the path: an 'ids' in the body never widens the booking.
    expect(Shipment::query()->pluck('order_id')->all())->toBe([$order->id]);

    OA::post($this, 'orders/' . $order->id . '/quiqup/step', [], $c, $csrf)->assertOk();
    $after = OA::get($this, 'orders/' . $order->id . '/quiqup', $c)->assertOk()->json('quiqup.shipment');
    expect($after['live'])->toBeTrue()
        ->and(Shipment::query()->where('order_id', $order->id)->value('parcels'))->toBe(2);
});

it('fails closed: a role without quiqup.ship cannot book, without quiqup.view sees no card, and Off answers 404', function () {
    $order = QuiqupKit::order();
    OA::member(OA::admin('support', 'sue@example.com', 'Sue'));
    [$c, $csrf] = OA::enrol($this, 'sue@example.com');

    // support has quiqup.view: the card, but no button.
    expect(OA::get($this, 'orders/' . $order->id, $c)->assertOk()->json('order.quiqup.can_ship'))->toBeFalse();
    foreach (['preview', 'schedule', 'step'] as $p) {
        OA::post($this, 'orders/' . $order->id . '/quiqup/' . $p, [], $c, $csrf)->assertStatus(403);
    }
    expect(Shipment::query()->count())->toBe(0);
    // MUTATION: drop refuse('quiqup.ship') from schedule() and support books a billed courier -- red.

    OA::member(OA::admin('editor', 'ed@example.com', 'Ed'));
    [$e] = OA::enrol($this, 'ed@example.com');
    OA::get($this, 'orders/' . $order->id . '/quiqup', $e)->assertStatus(403);

    OA::member(OA::admin('owner', 'own@example.com', 'Own'));
    [$o, $ocsrf] = OA::enrol($this, 'own@example.com');
    QuiqupConfig::query()->where('id', QuiqupSettings::OPTIONS_ROW)->update(['options' => array_replace(QuiqupSettings::defaults(), ['mode' => 'off'])]);
    OA::post($this, 'orders/' . $order->id . '/quiqup/preview', [], $o, $ocsrf)->assertStatus(404);
});
