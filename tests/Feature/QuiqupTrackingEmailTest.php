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

    // The migration's own copy of the words equals the classes the shop reads (it cannot read them: see rows()).
    foreach ($m::rows() as $field => [$en, $ar]) {
        $key = str_starts_with($field, 'store.') ? substr($field, 6) : null;
        expect($key !== null ? \App\Services\Translation\DeliveryTimelineStrings::ROWS[$key] : [\App\Services\Translation\InterfaceStrings::english($field), \App\Services\Translation\ArabicInterfaceDrafts::all()[$field] ?? null])->toBe([$en, $ar], $field);
    }
    expect((string) file_get_contents(base_path('database/migrations/2028_03_19_140000_quiqup_tracking_arabic.php')))->not->toContain('Strings::')->not->toContain('Drafts::');
    // MUTATION: read DeliveryTimelineStrings::ROWS in rows() again (the 2.60.730 rollback) -- red on the line above.
    expect($m::rows())->toHaveCount(8)
        ->and(DB::table('translations')->where('locale', 'ar')->whereIn('field', array_keys($m::rows()))->where('status', 'published')->count())->toBe(8)
        ->and(DB::table('translations')->where('field', 'store.delivery.track_now')->value('value'))->toBe('كلمات المالك');
});

/*
 * Owner, 20 Dec 2026: "if it's shipped manually, then the system should find the order id in quiqup before sending
 * shipped email against that order. and if order id not found in quiqup, then it should not include any quiqup
 * stuff in the email". Before this, an order marked Shipped by hand before Quiqup's first update reached the shop
 * got the plain email even though Quiqup already had it.
 */
function qqtLive(): Tests\Support\FakeQuiqupClient
{
    $fake = Tests\Support\FakeQuiqupClient::install(app());
    QuiqupKit::configure('live');
    $o = app(App\Services\Quiqup\QuiqupSettings::class)->options();
    $o['mode_log'] = [['at' => now()->subDays(3)->toIso8601String(), 'by' => 'Rafi', 'from' => 'testing', 'to' => 'live']];
    App\Models\QuiqupConfig::query()->where('id', App\Services\Quiqup\QuiqupSettings::OPTIONS_ROW)->update(['options' => $o]);
    Illuminate\Support\Facades\Cache::flush();

    return $fake;
}

function qqtBooked(Tests\Support\FakeQuiqupClient $fake, int $id, string $ref, string $phone = '0509999999'): void
{
    $fake->orders[$id] = ['id' => $id, 'uuid' => (string) Illuminate\Support\Str::uuid(), 'state' => 'ready_for_collection',
        'state_updated_at' => now()->utc()->format('Y-m-d\TH:i:s.u\Z'), 'created_at' => now()->subHour()->utc()->format('Y-m-d\TH:i:s\Z'),
        'partner_order_id' => $ref, 'kind' => 'partner_next_day', 'payment_mode' => 'paid_on_delivery',
        'tracking_url' => 'https://track-parcel.quiqup.com/aaaabbbbccccdddd' . $id, 'destination' => ['contact_phone' => $phone]];
}

it('finds an order marked Shipped by hand in Quiqup before the email goes, and the email says Shipped with Quiqup', function () {
    Illuminate\Support\Facades\Mail::fake();
    $fake = qqtLive();
    qqtBooked($fake, 10005101, '57170');
    $o = QuiqupKit::order(['order_number' => '57170', 'status' => 'processing']);

    app(App\Services\Orders\OrderStatus::class)->moveTo($o, 'shipped', 'Rafi', 'by hand');

    $s = App\Models\Shipment::query()->where('order_id', $o->id)->first();
    expect($s?->qq_id)->toBe(10005101);
    Illuminate\Support\Facades\Mail::assertSent(OrderStatusChanged::class, fn ($m) => $m->status === 'shipped'
        && $m->quiqup === ['id' => 10005101, 'url' => 'https://track-parcel.quiqup.com/aaaabbbbccccdddd10005101']
        && $m->ctaUrl === 'https://track-parcel.quiqup.com/aaaabbbbccccdddd10005101');
    // MUTATION: drop the findFor() call in OrderMailer::statusChanged and the email has no Quiqup box -- red.
});

it('sends the plain shipped email, nothing about Quiqup, when Quiqup has no such order', function () {
    Illuminate\Support\Facades\Mail::fake();
    $fake = qqtLive();
    qqtBooked($fake, 10005102, '57999');                 // a different order
    $o = QuiqupKit::order(['order_number' => '57171', 'status' => 'processing']);

    app(App\Services\Orders\OrderStatus::class)->moveTo($o, 'shipped', 'Rafi', 'by hand');

    expect(App\Models\Shipment::query()->where('order_id', $o->id)->exists())->toBeFalse();
    Illuminate\Support\Facades\Mail::assertSent(OrderStatusChanged::class, fn ($m) => $m->quiqup === null && str_contains($m->ctaUrl, '/track-my-order'));
});

it('reads Quiqup once for a bulk change, and never while Quiqup is not Live', function () {
    Illuminate\Support\Facades\Mail::fake();
    $fake = qqtLive();
    qqtBooked($fake, 10005103, '57180');
    qqtBooked($fake, 10005104, '57181');
    $a = QuiqupKit::order(['order_number' => '57180', 'status' => 'processing']);
    $b = QuiqupKit::order(['order_number' => '57181', 'status' => 'processing']);

    app(App\Services\Orders\OrderStatus::class)->moveTo($a, 'shipped', 'Rafi', 'bulk');
    app(App\Services\Orders\OrderStatus::class)->moveTo($b, 'shipped', 'Rafi', 'bulk');
    expect($fake->count('listOrders'))->toBe(1)
        ->and(App\Models\Shipment::query()->whereIn('order_id', [$a->id, $b->id])->count())->toBe(2);
    // MUTATION: drop the Cache::put in DeliveredMatcher::recent() and this reads twice -- red.

    $opts = app(App\Services\Quiqup\QuiqupSettings::class)->options();
    $opts['mode'] = 'off';
    App\Models\QuiqupConfig::query()->where('id', App\Services\Quiqup\QuiqupSettings::OPTIONS_ROW)->update(['options' => $opts]);
    Illuminate\Support\Facades\Cache::flush();
    $c = QuiqupKit::order(['order_number' => '57182', 'status' => 'processing']);
    app(App\Services\Orders\OrderStatus::class)->moveTo($c, 'shipped', 'Rafi', 'by hand');
    expect($fake->count('listOrders'))->toBe(1)
        ->and(App\Models\Shipment::query()->where('order_id', $c->id)->exists())->toBeFalse();
});

/*
 * Owner, 20 Dec 2026: "i want the wide design in desktop, in mobile it's fine." Track my order was a 400px column
 * on a 1280px screen. Desktop (>=1024px) now lays the form and the order on the left and the road map on the right;
 * the rules sit in a min-width:1024px block, so phones are unchanged, and a page with no order on it is
 * byte-identical (StorefrontEnglishUnchangedTest pins that half).
 */
it('lays a found order out wide on desktop only, and leaves the empty form as it was', function () {
    qqtShipped();
    $found = $this->get('/track-my-order?order=57170&email=mariam@example.test')->assertOk()->getContent();
    expect(substr_count($found, 'class="auth-grid kbbtr-w"'))->toBe(1)
        ->and(substr_count($found, '<div class="kbbtr-cols kbbtr-tl"><div class="kbbtr-l">'))->toBe(1)
        ->and(substr_count($found, '<div class="kbbtr-map">'))->toBe(1)
        ->and($found)->toContain('@media (min-width:1024px){' . "\n" . '.auth .auth-grid.kbbtr-w{max-width:1080px}');

    $empty = $this->get('/track-my-order')->assertOk()->getContent();
    expect($empty)->not->toContain('kbbtr-w')->not->toContain('kbbtr-cols')->not->toContain('min-width:1024px){' . "\n" . '.auth');
    // MUTATION: print the @media block without @if ($order) and the empty form page changes -- red here and in
    // StorefrontEnglishUnchangedTest.
});
