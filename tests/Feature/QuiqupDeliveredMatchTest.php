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
    expect($s->qq_id)->toBe(9001)->and($s->state)->toBe('delivery_complete')->and($s->active_key)->toBe($byNumber->id)->and($s->next_poll_at)->toBeNull();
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
    expect($call[2]['state'])->toBe('delivery_complete')->and($call[1])->toBe('live');
});

it('runs once an hour from the minute cron while Live with the switch on, and not with it off', function () {
    $o = QuiqupKit::order(['order_number' => '57400', 'status' => 'shipped']);
    qmDelivered($this->fake, 9030, '57400', null);

    app(QuiqupSettings::class)->setOption('match_auto', false);
    Artisan::call('kbb:quiqup-sync');
    expect(Order::query()->find($o->id)->status)->toBe('shipped');

    app(QuiqupSettings::class)->setOption('match_auto', true);
    Cache::flush();                                            // the next hour
    Artisan::call('kbb:quiqup-sync');
    expect(Order::query()->find($o->id)->status)->toBe('completed');

    $reads = $this->fake->count('listOrders');
    Artisan::call('kbb:quiqup-sync');
    expect($this->fake->count('listOrders'))->toBe($reads);   // the same hour: no second read
    expect(app(QuiqupSettings::class)->options()['match_last']['numbers'])->toBe(['57400']);
});

it('puts both endpoints behind their own capability and fails closed', function () {
    expect(AdminCapabilities::forPath('POST', 'admin-api/quiqup-match'))->toBe('quiqup.ship')
        ->and(AdminCapabilities::forPath('POST', 'admin-api/quiqup-match-auto'))->toBe('quiqup.settings');
    $this->actingAs(QuiqupKit::admin('support'), 'admin')->postJson('/admin-api/quiqup-match', ['apply' => true])->assertStatus(403);
    $this->actingAs(QuiqupKit::admin('manager'), 'admin')->postJson('/admin-api/quiqup-match-auto', ['on' => false])->assertStatus(403);
    expect(app(QuiqupSettings::class)->options()['match_auto'])->toBeTrue();
});
