<?php

declare(strict_types=1);

use App\Models\Order;
use App\Models\Shipment;
use App\Services\Quiqup\QuiqupResult;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeQuiqupClient;
use Tests\Support\QuiqupKit;
use Tests\Support\QuiqupRoutes;

/*
 * Cancel, labels and the Delivery card (QUIQUP-PLAN §3.3). Prevents: one
 * refusal cancelling nothing for a whole batch; a cancelled DELIVERY
 * cancelling the SALE; a blank label printed and stuck on a parcel.
 */

beforeEach(function () {
    Http::preventStrayRequests();
    $this->fake = FakeQuiqupClient::install($this->app);
    QuiqupRoutes::wire($this->app);
    QuiqupKit::configure('sandbox', 'k', ['test' => ['emails' => [], 'phones' => ['+971501234567'], 'orders' => []]]);
    $this->actingAs(QuiqupKit::admin('owner'), 'admin');
});

function qqBooked(): Order
{
    $o = QuiqupKit::order();
    test()->postJson('/admin-api/quiqup-schedule', ['ids' => [$o->id]])->assertOk();
    test()->postJson('/admin-api/quiqup-step', ['ids' => [$o->id]])->assertOk()->assertJsonPath('results.0.ok', true);

    return $o;
}

it('cancels one order per call and leaves our order status alone', function () {
    $o = qqBooked();

    $this->postJson('/admin-api/quiqup-cancel', ['order_id' => $o->id, 'reason' => 'Customer asked'])->assertOk()->assertJsonPath('ok', true);

    $call = collect($this->fake->calls)->firstWhere(0, 'cancel');
    expect($call[2])->toBe(['order_ids' => [Shipment::where('order_id', $o->id)->value('qq_id')], 'reason' => 'Customer asked'])
        ->and(Order::find($o->id)->status)->toBe('processing')
        ->and(Shipment::where('order_id', $o->id)->value('job'))->toBe('cancelled')
        ->and(Shipment::where('order_id', $o->id)->value('active_key'))->toBeNull();
});

it('refuses to cancel once a courier is on the way, without calling Quiqup, and says where to do it', function () {
    $o = qqBooked();
    Shipment::where('order_id', $o->id)->update(['state' => 'out_for_collection']);

    $r = $this->postJson('/admin-api/quiqup-cancel', ['order_id' => $o->id])->assertStatus(422);
    expect($r->json('message'))->toContain('Quiqdash')->and($this->fake->count('cancel'))->toBe(0)
        ->and($r->json('dashboard'))->toBe('https://quiqdash-beta.staging.quiqup.com');
});

it('shows Quiqup\'s own refusal text when it refuses a cancel', function () {
    $o = qqBooked();
    $this->fake->script['cancel'][] = \App\Services\Quiqup\QuiqupErrors::describe(422, ['api_error' => ['message' => 'Order already has a courier assigned']]);

    $this->postJson('/admin-api/quiqup-cancel', ['order_id' => $o->id])->assertStatus(422)
        ->assertJsonPath('message', 'HTTP 422 — Order already has a courier assigned');
    expect(Shipment::where('order_id', $o->id)->value('active_key'))->toBe($o->id);
});

it('streams a real PDF for booked orders, refuses Quiqup\'s zero-byte answer, and caps at 25', function () {
    $a = qqBooked();
    $b = qqBooked();

    $r = $this->get('/admin-api/quiqup-labels?ids=' . $a->id . ',' . $b->id)->assertOk();
    expect($r->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($r->getContent())->toStartWith('%PDF')
        ->and($r->headers->get('Cache-Control'))->toContain('no-store');
    expect(collect($this->fake->calls)->firstWhere(0, 'labels')[2])->toHaveCount(2);

    $this->fake->script['labels'][] = new QuiqupResult(200, null, '', 'Quiqup returned an empty label (HTTP 200, 0 bytes).');
    $this->getJson('/admin-api/quiqup-labels?ids=' . $a->id)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'empty label'));

    $this->getJson('/admin-api/quiqup-labels?ids=' . implode(',', range(1, 26)))->assertStatus(422);
    $this->getJson('/admin-api/quiqup-labels?ids=' . QuiqupKit::order()->id)->assertStatus(422);
});

it('gives the Delivery card its booking, history and what this admin may do', function () {
    $o = qqBooked();
    $r = $this->getJson('/admin-api/quiqup-shipment?order=' . $o->id)->assertOk();

    expect($r->json('shipment.job'))->toBe('created')
        ->and($r->json('shipment.cancellable'))->toBeTrue()
        ->and($r->json('shipment.test'))->toBeTrue()
        ->and($r->json('events.0.state'))->toBe('pending')
        ->and($r->json('is_test'))->toBeTrue()
        ->and($r->json('can_ship'))->toBeTrue()
        ->and(json_encode($r->json()))->not->toContain('request_uuid')->not->toContain('draft');
});

it('finds the Delivery card by the order number on the page, however the order was opened', function () {
    // On the shop (18 Dec 2026) order #31663 showed no Delivery card at all:
    // the card only knew an order id when the owner pressed the list's View
    // button, and opening it by clicking the row, pressing Enter or reloading
    // left it with none. It now asks by the number in the page heading.
    $o = qqBooked();
    $r = $this->getJson('/admin-api/quiqup-shipment?number=' . urlencode((string) $o->order_number))->assertOk();
    expect($r->json('order_id'))->toBe($o->id)
        ->and($r->json('order_number'))->toBe($o->order_number)
        ->and($r->json('shipment.job'))->toBe('created');
    $this->getJson('/admin-api/quiqup-shipment?number=no-such-number')->assertNotFound();

    $js = file_get_contents(resource_path('views/admin/partials/quiqup-orders.blade.php'));
    expect($js)->toContain("quiqup-shipment?number=")->not->toContain("quiqup-shipment?order=");
    // MUTATION: load the card with ?order=openedId again and the second expectation is red.
});

it('draws each Delivery timeline step as dot + full-width text', function () {
    // On the shop (18 Dec 2026) "Ready for collection" wrapped one word per
    // line: each <li> holds <span></span><div>, and a ::before dot made THREE
    // grid items in a two-column grid, so the text fell into the 14px dot
    // column. The span is the dot now; nothing else may add a grid item.
    $css = file_get_contents(resource_path('views/admin/partials/quiqup-orders.blade.php'));
    expect($css)->toContain('.qqo-card .qqo-tl li>span{')
        ->not->toContain('.qqo-tl li::before')
        ->toContain("'<li><span></span><div>'");
    // MUTATION: put the li::before dot back and this is red.
});

it('keeps booking after the panel closes and ends with one closable bar at the top', function () {
    // Owner, 18 Dec 2026: "when i schedule it from our website, it should give
    // success message ... work in the background and once completed ... display
    // me success bar on the top of the dashboard with cross icon." The loop used
    // to return the moment the panel closed and said nothing when it finished.
    $js = file_get_contents(resource_path('views/admin/partials/quiqup-orders.blade.php'));
    $go = substr($js, strpos($js, 'async function go(ids)'), 2600);
    expect($go)->not->toContain('if (!sheetOpen(t)) return;')
        ->toContain('doneBar(c, firstErr, stopped');
    expect($js)->toContain("el.id = 'qqoDone'")
        ->toContain('document.body.appendChild(el);')          // outside #content: no screen paints over it
        ->toContain('class="qqo-done-x" aria-label="Close">×</button>')
        ->toContain('.qqo-done{position:fixed;top:12px');
    // MUTATION: put "if (!sheetOpen(t)) return;" back inside the step loop and this is red.
});

it('refreshes one booking from Quiqup on request', function () {
    $o = qqBooked();
    $qq = Shipment::where('order_id', $o->id)->value('qq_id');
    $this->fake->move($qq, 'out_for_collection', now()->addMinute()->utc()->format('Y-m-d\TH:i:s.u\Z'));

    $this->postJson('/admin-api/quiqup-refresh', ['order_id' => $o->id])->assertOk()
        ->assertJsonPath('shipment.shipment.state', 'out_for_collection');
});
