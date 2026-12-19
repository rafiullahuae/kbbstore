<?php

declare(strict_types=1);

use App\Mail\OrderStatusChanged;
use Illuminate\Support\Facades\DB;
use Tests\Support\QuiqupKit;

/*
 * Owner, 19 Dec 2026: "update in the shipped email about box type, Shipped with Quiqup with their
 * https://track-parcel.quiqup.com/ tracking url and the order id from quiqup itself mentioned. and upon Track
 * Order it should lead to the quiqup website ... and ALSO on our tracking page ... Shipped by Quiqup, Track Now."
 * Before 2.60.730 a Quiqup-shipped order's email said "your tracking number is your order number" and its
 * button opened our own page; Quiqup's own parcel number and link were never shown to the customer.
 */

const QQT_URL = 'https://track-parcel.quiqup.com/3f9c2a7e-5b1d-4c8e-9a6f-2d7e1b4c8a90';

function qqtShipped(array $ship = []): App\Models\Order
{
    $o = QuiqupKit::order(['order_number' => '57170', 'status' => 'shipped', 'ship_state' => 'out_for_delivery', 'email' => 'mariam@example.test']);
    QuiqupKit::shipment($o, array_merge(['env' => 'live', 'qq_id' => 10005101, 'state' => 'out_for_delivery', 'tracking_url' => QQT_URL], $ship));

    return $o;
}

it('says Shipped with Quiqup, names Quiqup\'s order number and sends the button to Quiqup\'s own tracking page', function () {
    $o = qqtShipped();
    $m = new OrderStatusChanged($o, 'shipped');
    $html = $m->render();

    expect($html)->toContain('Shipped with Quiqup')->toContain('Quiqup order number: 10005101')
        ->toContain('href="' . QQT_URL . '"')->toContain('Track with Quiqup')
        ->not->toContain('Your tracking number is your order number');
    expect($m->ctaUrl)->toBe(QQT_URL);

    $text = view('emails.order-status-text', $m->content()->with + ['order' => $m->order])->render();
    expect($text)->toContain('Shipped with Quiqup')->toContain('10005101')->toContain(QQT_URL)->toContain('TRACK WITH QUIQUP');
    // MUTATION: drop the `$status === 'shipped' && $quiqup !== null` arm in order-status.blade.php -- red.
});

it('leaves the shipped email exactly as before when there is no Quiqup parcel, a cancelled one, or a link that is not Quiqup\'s', function () {
    $plain = QuiqupKit::order(['order_number' => '57171', 'status' => 'shipped']);
    $cancelled = QuiqupKit::order(['order_number' => '57172', 'status' => 'shipped']);
    QuiqupKit::shipment($cancelled, ['state' => 'cancelled', 'tracking_url' => QQT_URL]);
    $forged = QuiqupKit::order(['order_number' => '57173', 'status' => 'shipped']);
    QuiqupKit::shipment($forged, ['tracking_url' => 'https://track-parcel.quiqup.com.evil.example/3f9c2a7e-5b1d-4c8e-9a6f']);

    foreach ([$plain, $cancelled, $forged] as $o) {
        $m = new OrderStatusChanged($o, 'shipped');
        $html = $m->render();
        expect($m->quiqup)->toBeNull()
            ->and($html)->not->toContain('Quiqup')->toContain('Your tracking number is your order number')
            ->and($m->ctaUrl)->toContain('/track-my-order');
    }
    // MUTATION: drop ShipmentSync::trackingUrl() from quiqupParcel() and the forged host reaches the email -- red.
});

it('keeps every other status email as it was, Quiqup parcel or not', function () {
    $o = qqtShipped();
    foreach (['processing', 'completed'] as $st) {
        expect((new OrderStatusChanged($o, $st))->render())->not->toContain('Shipped with Quiqup')->not->toContain(QQT_URL);
    }
});

it('shows Shipped by Quiqup, the Quiqup order and one Track now button on Track my order', function () {
    qqtShipped();
    $r = $this->get('/track-my-order?order=57170&email=mariam@example.test')->assertOk();
    $html = $r->getContent();

    expect($html)->toContain('Shipped by Quiqup')->toContain('Quiqup order 10005101')
        ->and(substr_count($html, 'class="kdt-go" href="' . QQT_URL . '"'))->toBe(1)
        ->and($html)->not->toContain('class="kdt-live"');   // the strip's button replaces the old bottom link
    // MUTATION: remove the kdt-qq strip from delivery-timeline.blade.php -- red.
});

it('publishes the Arabic for the email box and the tracking strip, and leaves the owner\'s own words alone', function () {
    $m = require base_path('database/migrations/2028_03_19_140000_quiqup_tracking_arabic.php');
    DB::table('translations')->where('locale', 'ar')->whereIn('field', array_keys($m::rows()))->delete();
    DB::table('translations')->insert(['locale' => 'ar', 'group' => 'ui', 'item_id' => 0, 'field' => 'store.delivery.track_now', 'value' => 'كلمات المالك',
        'status' => 'published', 'source' => 'manual', 'source_hash' => sha1('Track now'), 'created_at' => now(), 'updated_at' => now()]);

    $m->up();

    expect($m::rows())->toHaveCount(8)
        ->and(DB::table('translations')->where('locale', 'ar')->whereIn('field', array_keys($m::rows()))->where('status', 'published')->count())->toBe(8)
        ->and(DB::table('translations')->where('field', 'store.delivery.track_now')->value('value'))->toBe('كلمات المالك');
});
