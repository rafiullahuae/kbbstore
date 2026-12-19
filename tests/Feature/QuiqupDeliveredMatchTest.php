<?php

declare(strict_types=1);

use App\Models\Order;
use App\Models\QuiqupConfig;
use App\Models\Shipment;
use App\Services\Quiqup\DeliveredMatcher;
use App\Services\Quiqup\QuiqupSettings;
use App\Support\AdminCapabilities;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeQuiqupClient;
use Tests\Support\QuiqupKit;
use Tests\Support\QuiqupRoutes;

/*
 * Owner, 19 Dec 2026: "when i put the status manually as shipped, and it's completed in quiqup, then it should
 * also complete in the website too ... comparing with quiqup, by order number, by phone. from the moment i made
 * the quiqup live". Orders booked straight in Quiqdash had no shipment row here, so Quiqup's "delivered" never
 * reached them: they sat at Shipped for good.
 */

beforeEach(function () {
    $this->fake = FakeQuiqupClient::install($this->app);
    QuiqupRoutes::wire($this->app);
    QuiqupKit::configure('live');
    $o = app(QuiqupSettings::class)->options();
    $o['mode_log'] = [['at' => now()->subDays(3)->toIso8601String(), 'by' => 'Rafi', 'from' => 'testing', 'to' => 'live']];
    QuiqupConfig::query()->where('id', QuiqupSettings::OPTIONS_ROW)->update(['options' => $o]);
    Cache::flush();
});

/** A Quiqup order booked in Quiqdash and delivered. */
function qmDelivered(FakeQuiqupClient $fake, int $id, ?string $ref, ?string $phone, ?string $created = null): void
{
    $fake->orders[$id] = [
        'id' => $id, 'uuid' => (string) \Illuminate\Support\Str::uuid(), 'state' => 'delivery_complete',
        'state_updated_at' => now()->utc()->format('Y-m-d\TH:i:s.u\Z'), 'created_at' => $created ?? now()->subDay()->utc()->format('Y-m-d\TH:i:s\Z'),
        'partner_order_id' => $ref, 'kind' => 'partner_next_day', 'payment_mode' => 'paid_on_delivery',
        'tracking_url' => 'https://track-parcel.quiqup.com/x' . $id, 'destination' => ['contact_phone' => $phone],
    ];
}

it('completes by order number, or by phone on the one Shipped order, and links each to its Quiqup number', function () {
    $byNumber = QuiqupKit::order(['order_number' => '57172', 'status' => 'shipped', 'phone' => '0501111111']);
    $byPhone = QuiqupKit::order(['order_number' => '57180', 'status' => 'shipped', 'phone' => '+971 50 222 2222']);
    $stillProcessing = QuiqupKit::order(['order_number' => '57190', 'status' => 'processing', 'phone' => '0503333333']);
    qmDelivered($this->fake, 9001, 'KBB-57172', '0509999999');      // the number wins over a phone that matches nothing
    qmDelivered($this->fake, 9002, null, '00971502222222');          // no reference: phone, in another spelling
    qmDelivered($this->fake, 9003, null, '0503333333');              // phone of an order that is NOT shipped: never guessed

    $this->actingAs(QuiqupKit::admin('owner'), 'admin');
    $check = $this->postJson('/admin-api/quiqup-match', ['apply' => false])->assertOk();
    expect(collect($check->json('matched'))->pluck('number')->sort()->values()->all())->toBe(['57172', '57180'])
        ->and(collect($check->json('matched'))->firstWhere('number', '57172')['by'])->toBe('order number')
        ->and(collect($check->json('matched'))->firstWhere('number', '57180')['by'])->toBe('phone')
        ->and($check->json('unmatched.0.qq_id'))->toBe(9003)
        ->and($check->json('unmatched.0.phone'))->toBe('••• 3333');
    expect(Order::query()->find($byNumber->id)->status)->toBe('shipped');   // Check changes nothing

    $this->postJson('/admin-api/quiqup-match', ['apply' => true])->assertOk()->assertJsonCount(2, 'done');

    expect(Order::query()->find($byNumber->id)->status)->toBe('completed')
        ->and(Order::query()->find($byPhone->id)->status)->toBe('completed')
        ->and(Order::query()->find($stillProcessing->id)->status)->toBe('processing');
    $s = Shipment::query()->where('order_id', $byNumber->id)->first();
    expect($s->qq_id)->toBe(9001)->and($s->state)->toBe('delivery_complete')->and($s->active_key)->toBe($byNumber->id);
    expect(\App\Models\OrderNote::query()->where('order_id', $byPhone->id)->where('content', 'like', '%matched by phone%')->exists())->toBeTrue();

    // A second run finds them linked and does nothing.
    $again = $this->postJson('/admin-api/quiqup-match', ['apply' => true])->assertOk();
    expect($again->json('linked'))->toBe(2)->and($again->json('done'))->toBe([]);
    // MUTATION: drop "$o->status === 'shipped'" from the phone rule and the processing order 57190 is completed -- red.
});

it('never guesses between two Shipped orders with the same phone, or two orders sharing digits', function () {
    $a = QuiqupKit::order(['order_number' => '57200', 'status' => 'shipped', 'phone' => '0504444444']);
    $b = QuiqupKit::order(['order_number' => '57201', 'status' => 'shipped', 'phone' => '0504444444']);
    qmDelivered($this->fake, 9010, '', '0504444444');

    $this->actingAs(QuiqupKit::admin('owner'), 'admin');
    $r = $this->postJson('/admin-api/quiqup-match', ['apply' => true])->assertOk();

    expect($r->json('done'))->toBe([])->and($r->json('check.0.reason'))->toContain('2 shipped orders')
        ->and(Order::query()->whereIn('id', [$a->id, $b->id])->pluck('status')->unique()->all())->toBe(['shipped']);
});

it('only reads Quiqup orders made since Live, and skips orders the website booked itself', function () {
    $old = QuiqupKit::order(['order_number' => '57300', 'status' => 'shipped']);
    qmDelivered($this->fake, 9020, '57300', null, now()->subDays(10)->utc()->format('Y-m-d\TH:i:s\Z'));   // before Live
    $booked = QuiqupKit::order(['order_number' => '57301', 'status' => 'shipped']);
    QuiqupKit::shipment($booked, ['env' => 'live', 'qq_id' => 9021, 'state' => 'out_for_delivery']);
    qmDelivered($this->fake, 9021, '57301', null);

    $r = app(DeliveredMatcher::class)->run(true);

    expect($r['read'])->toBe(1)->and($r['linked'])->toBe(1)->and($r['done'])->toBe([])
        ->and(Order::query()->find($old->id)->status)->toBe('shipped');
    $call = collect($this->fake->calls)->firstWhere(0, 'listOrders');
    // Since Live every state is read (a parcel still on its way is linked too), not only delivered ones.
    expect($call[2])->not->toHaveKey('state')->and($call[1])->toBe('live');
});

it('runs every 15 minutes from the minute cron while Live with the switch on, and not with it off', function () {
    $o = QuiqupKit::order(['order_number' => '57400', 'status' => 'shipped']);
    qmDelivered($this->fake, 9030, '57400', null);

    app(QuiqupSettings::class)->setOption('match_auto', false);
    Artisan::call('kbb:quiqup-sync');
    expect(Order::query()->find($o->id)->status)->toBe('shipped');

    app(QuiqupSettings::class)->setOption('match_auto', true);
    Cache::flush();                                            // the next quarter hour
    Artisan::call('kbb:quiqup-sync');
    expect(Order::query()->find($o->id)->status)->toBe('completed');

    $reads = $this->fake->count('listOrders');
    Artisan::call('kbb:quiqup-sync');
    expect($this->fake->count('listOrders'))->toBe($reads);   // the same quarter hour: no second read
    expect(app(QuiqupSettings::class)->options()['match_last']['numbers'])->toBe(['57400']);
});

it('puts both endpoints behind their own capability and fails closed', function () {
    expect(AdminCapabilities::forPath('POST', 'admin-api/quiqup-match'))->toBe('quiqup.ship')
        ->and(AdminCapabilities::forPath('POST', 'admin-api/quiqup-match-auto'))->toBe('quiqup.settings');
    $this->actingAs(QuiqupKit::admin('support'), 'admin')->postJson('/admin-api/quiqup-match', ['apply' => true])->assertStatus(403);
    $this->actingAs(QuiqupKit::admin('manager'), 'admin')->postJson('/admin-api/quiqup-match-auto', ['on' => false])->assertStatus(403);
    expect(app(QuiqupSettings::class)->options()['match_auto'])->toBeTrue();
});

/*
 * Owner, 19 Dec 2026: "i also need to complete previous orders. but silently, no emails should go out to customer
 * ... in the user account, the orders must show completed ... give me the proper list so i can confirm and then
 * the system can complete those orders."
 */
it('lists previous orders for confirmation, and completes only the ticked ones, silently', function () {
    \Illuminate\Support\Facades\Mail::fake();
    $placed = now()->subDays(20);
    $a = QuiqupKit::order(['order_number' => '55001', 'status' => 'processing', 'created_at' => $placed]);
    $b = QuiqupKit::order(['order_number' => '55002', 'status' => 'shipped', 'phone' => '0508880001', 'created_at' => $placed]);
    $c = QuiqupKit::order(['order_number' => '55003', 'status' => 'shipped', 'created_at' => $placed]);
    $before = now()->subDays(15)->utc()->format('Y-m-d\TH:i:s\Z');
    qmDelivered($this->fake, 9101, '55001', null, $before);
    qmDelivered($this->fake, 9102, null, '+971508880001', $before);
    qmDelivered($this->fake, 9103, '55003', null, $before);
    qmDelivered($this->fake, 9104, '55009', null);                  // after Live: not a previous order

    $this->actingAs(QuiqupKit::admin('owner'), 'admin');
    $from = now('Asia/Dubai')->subDays(30)->format('Y-m-d');

    $list = $this->postJson('/admin-api/quiqup-match', ['previous_from' => $from, 'apply' => false])->assertOk();
    expect(collect($list->json('matched'))->pluck('number')->sort()->values()->all())->toBe(['55001', '55002', '55003'])
        ->and($list->json('matched.0'))->toHaveKeys(['name', 'placed', 'delivered', 'total'])
        ->and(Order::query()->whereIn('id', [$a->id, $b->id, $c->id])->pluck('status')->sort()->values()->all())->toBe(['processing', 'shipped', 'shipped']);

    // Nothing ticked: refused, nothing moves.
    $this->postJson('/admin-api/quiqup-match', ['previous_from' => $from, 'apply' => true, 'ids' => []])->assertStatus(422);

    // He confirms two of the three.
    $done = $this->postJson('/admin-api/quiqup-match', ['previous_from' => $from, 'apply' => true, 'ids' => [$a->id, $b->id]])->assertOk();
    expect($done->json('done'))->toHaveCount(2)
        ->and(Order::query()->find($a->id)->status)->toBe('completed')
        ->and(Order::query()->find($b->id)->status)->toBe('completed')
        ->and(Order::query()->find($c->id)->status)->toBe('shipped');    // not ticked: untouched
    // MUTATION: drop the $onlyIds check in run() and 55003 is completed too -- red.

    // Silent: no email of any kind, no review request scheduled; the record note says so.
    \Illuminate\Support\Facades\Mail::assertNothingSent();
    \Illuminate\Support\Facades\Mail::assertNothingQueued();
    expect(DB::table('review_requests')->whereIn('order_id', [$a->id, $b->id])->count())->toBe(0)
        ->and(\App\Models\OrderNote::query()->where('order_id', $a->id)->where('content', 'like', '%Completed silently%')->exists())->toBeTrue();
    // MUTATION: call $move() without whileSuppressed() in complete() and the completed email goes -- red.
});

it('still writes to the customer for orders since Live (only previous orders are silent)', function () {
    \Illuminate\Support\Facades\Mail::fake();
    $o = QuiqupKit::order(['order_number' => '57500', 'status' => 'shipped']);
    qmDelivered($this->fake, 9200, '57500', null);

    app(DeliveredMatcher::class)->run(true);

    expect(Order::query()->find($o->id)->status)->toBe('completed')
        ->and(DB::table('review_requests')->where('order_id', $o->id)->count())->toBe(1);
    // MUTATION: pass $silent = true for the since-Live run and this order gets no review request -- red.
});

it('refuses a start date on or after Live for previous orders', function () {
    $this->actingAs(QuiqupKit::admin('owner'), 'admin');
    $this->postJson('/admin-api/quiqup-match', ['previous_from' => now('Asia/Dubai')->format('Y-m-d')])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'before Quiqup went Live'));
    $this->postJson('/admin-api/quiqup-match', ['previous_from' => 'yesterday'])->assertStatus(422);
});

/*
 * Owner, 19 Dec 2026: "The system is not detecting, for example 57170 i made the shipped myself. so when quiqup
 * received this order, the quiqup must see that in the website already shipped, so the quiqup will update the
 * statuses further like completion etc." The webhook dropped every Quiqup id it had no shipment for, and the
 * check read only delivered orders, so a Quiqdash booking was never followed while it was on its way.
 */
it('links a Quiqdash order on its way, keeps it Shipped, then completes it when Quiqup delivers', function () {
    $o = QuiqupKit::order(['order_number' => '57170', 'status' => 'shipped']);
    qmDelivered($this->fake, 9300, '57170', null);
    $this->fake->move(9300, 'out_for_delivery');

    $r = app(DeliveredMatcher::class)->run(true);
    $s = Shipment::query()->where('order_id', $o->id)->first();
    expect($r['done'])->toHaveCount(1)
        ->and($s->qq_id)->toBe(9300)->and($s->state)->toBe('out_for_delivery')->and($s->active_key)->toBe($o->id)
        ->and(Order::query()->find($o->id)->status)->toBe('shipped')
        ->and(\App\Models\OrderNote::query()->where('order_id', $o->id)->where('content', 'like', '%booked in Quiqdash%')->exists())->toBeTrue();

    // Quiqup delivers: the ordinary poll now follows it, as for an order the website booked.
    $this->fake->move(9300, 'delivery_complete');
    Shipment::query()->whereKey($s->id)->update(['next_poll_at' => now()->subMinute()]);
    Artisan::call('kbb:quiqup-sync');
    expect(Order::query()->find($o->id)->status)->toBe('completed');
    // MUTATION: put the "state === delivery_complete" filter back on the live window and 57170 is never linked -- red.
});

it('links an unknown Quiqup id from its webhook by order number, and moves the order at once', function () {
    $o = QuiqupKit::order(['order_number' => '57170', 'status' => 'shipped']);
    $body = QuiqupKit::json('webhook-ready-for-collection.json');
    $body['payload'] = array_merge($body['payload'], ['id' => 9400, 'client_order_id' => 9400, 'uuid' => (string) \Illuminate\Support\Str::uuid(),
        'state' => 'delivery_complete', 'state_updated_at' => now()->utc()->format('Y-m-d\TH:i:s.u\Z'), 'partner_order_id' => '#57170']);
    $raw = json_encode($body);

    $this->call('POST', '/api/shipping/quiqup/webhook/' . QuiqupKit::URL_SECRET, [], [], [], QuiqupKit::signed($raw), $raw)
        ->assertOk()->assertExactJson(['result' => 'ok']);

    $s = Shipment::query()->where('order_id', $o->id)->first();
    expect($s?->qq_id)->toBe(9400)->and($s->state)->toBe('delivery_complete')
        ->and(Order::query()->find($o->id)->status)->toBe('completed');
    // MUTATION: drop the linkFromWebhook() call in QuiqupWebhookController and the answer is "ignored" -- red.
});

it('still ignores a webhook it cannot match, and never links one to an order already finished', function () {
    $done = QuiqupKit::order(['order_number' => '57171', 'status' => 'completed']);
    foreach ([['9401', '57999'], ['9402', '57171']] as [$id, $ref]) {
        $body = QuiqupKit::json('webhook-ready-for-collection.json');
        $body['payload'] = array_merge($body['payload'], ['id' => (int) $id, 'partner_order_id' => $ref, 'destination' => ['contact_phone' => '0507777777'],
            'state' => 'out_for_delivery', 'state_updated_at' => now()->utc()->format('Y-m-d\TH:i:s.u\Z')]);
        $raw = json_encode($body);
        $this->call('POST', '/api/shipping/quiqup/webhook/' . QuiqupKit::URL_SECRET, [], [], [], QuiqupKit::signed($raw), $raw)
            ->assertOk()->assertExactJson(['result' => 'ignored']);
    }
    expect(Shipment::query()->count())->toBe(0)->and(Order::query()->find($done->id)->status)->toBe('completed');
});
