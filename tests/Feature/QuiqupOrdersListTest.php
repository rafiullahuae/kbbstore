<?php

declare(strict_types=1);

use App\Services\Quiqup\QuiqupSettings;
use App\Models\QuiqupConfig;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeQuiqupClient;
use Tests\Support\QuiqupKit;
use Tests\Support\QuiqupRoutes;

/*
 * Store -> Orders with Quiqup in use (owner, 18 Dec 2026): "i want proper seperate page under orders or tab on
 * the orders page, 'Scheduled' so i can see all the scheduled orders. this will help me to find the skipped
 * orders which are not scheduled yet ... give some icon type status". Before this the list could not tell a
 * booked order from one nobody had scheduled, so a skipped order was found only by opening each one.
 */

beforeEach(function () {
    FakeQuiqupClient::install($this->app);
    QuiqupRoutes::wire($this->app);
    QuiqupKit::configure('sandbox');
    $this->actingAs(QuiqupKit::admin('owner'), 'admin');
});

it('tabs Scheduled and Not scheduled, counts them, and marks each row', function () {
    $booked = QuiqupKit::order();
    QuiqupKit::shipment($booked);
    $skipped = QuiqupKit::order();                                   // Processing, never booked
    $refused = QuiqupKit::order();
    QuiqupKit::shipment($refused, ['active_key' => null, 'job' => 'failed', 'qq_id' => null]);   // a refusal is not a booking
    $done = QuiqupKit::order(['status' => 'completed']);              // not waiting for a courier

    $all = $this->getJson('/admin-api/orders-list')->assertOk();
    expect($all->json('counts.qq_scheduled'))->toBe(1)
        ->and($all->json('counts.qq_unscheduled'))->toBe(2);
    $rows = collect($all->json('orders'))->keyBy('id');
    expect($rows[$booked->id]['qq'])->toBeTrue()
        ->and($rows[$skipped->id]['qq'])->toBeFalse()
        ->and($rows[$refused->id]['qq'])->toBeFalse()
        ->and($rows[$done->id]['qq'])->toBeFalse();

    $on = collect($this->getJson('/admin-api/orders-list?filter=qq_scheduled')->assertOk()->json('orders'))->pluck('id')->all();
    $off = collect($this->getJson('/admin-api/orders-list?filter=qq_unscheduled')->assertOk()->json('orders'))->pluck('id')->sort()->values()->all();
    expect($on)->toBe([$booked->id])
        ->and($off)->toBe(collect([$skipped->id, $refused->id])->sort()->values()->all());
    // MUTATION: drop "AND qs.active_key IS NOT NULL" from QQ_BOOKED and the refused order reads as scheduled -- red.
});

it('leaves the list exactly as it was while Quiqup is Off', function () {
    QuiqupConfig::query()->where('id', QuiqupSettings::OPTIONS_ROW)->update(['options' => array_replace(QuiqupSettings::defaults(), ['mode' => 'off'])]);
    QuiqupKit::shipment(QuiqupKit::order());

    $r = $this->getJson('/admin-api/orders-list')->assertOk();
    expect($r->json('counts'))->not->toHaveKey('qq_scheduled')->not->toHaveKey('qq_unscheduled')
        ->and($r->json('orders.0'))->not->toHaveKey('qq');
});

it('costs the same number of queries for 20 orders and for 60', function () {
    $count = function (int $n) {
        for ($i = 0; $i < $n; $i++) {
            $o = QuiqupKit::order();
            if ($i % 2) {
                QuiqupKit::shipment($o);
            }
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson('/admin-api/orders-list?per_page=100')->assertOk();
        $q = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $q;
    };

    // The first open of a session does one-off work whatever this change does, so measure two warm lists.
    $count(3);
    expect($count(20))->toBe($count(40));
    // MUTATION: look each row's shipment up in rowToApi() instead of the EXISTS column and 40 costs more -- red.
});

it('draws the row icon, the two tabs and the order page button in the console', function () {
    $app = file_get_contents(resource_path('views/admin/app.blade.php'));
    $qq = file_get_contents(resource_path('views/admin/partials/quiqup-orders.blade.php'));

    expect(substr_count($app, "+ '</a>' + olQq(o) + '</div>'"))->toBe(1)
        ->and($app)->toContain("chips.push(['qq_unscheduled', 'Not scheduled · Quiqup']);")
        ->toContain("chips.push(['qq_scheduled', 'Scheduled · Quiqup']);")
        ->toContain("'.olqq svg{flex:none}.olqq.on{color:#15a85a}.olqq.off{color:#b3bac7}'")
        ->toContain('<svg width="17" height="17"');
    expect($qq)->toContain("data-qqo-book>Schedule with Quiqup…</button>")
        ->toContain("if ((b = t.closest('[data-qqo-book]'))) { if (openedId) open([parseInt(openedId, 10)], b); return; }");
});
