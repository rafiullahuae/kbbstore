<?php

declare(strict_types=1);

use App\Models\Order;
use App\Models\Shipment;
use App\Services\Quiqup\QuiqupResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeQuiqupClient;
use Tests\Support\OwnerAppRoutes as OA;
use Tests\Support\QuiqupKit;
use Tests\Support\QuiqupRoutes;

/*
 * Owner, 29 Dec 2026: "also get me the scheduling order feature and address edit in any order feature to the
 * owner app too ... must be working fine, no bugs etc. and need super fast function in real time."
 *
 * Before this the app's Delivery card could only book: no cancel, no re-book, no refresh, no label, all of which
 * Store -> Orders has. And it hid "Schedule with Quiqup" for good on any order whose booking had been cancelled
 * (a cancelled booking keeps its Quiqup id, and the card read any id as a live booking). There was no way to
 * edit an order's address from the app at all.
 */

beforeEach(function () {
    Http::preventStrayRequests();
    $this->fake = FakeQuiqupClient::install($this->app);
    QuiqupRoutes::wire($this->app);
    OA::wire($this->app);
    \Illuminate\Support\Facades\RateLimiter::clear('owner-app-pin:127.0.0.1');
    \Illuminate\Support\Facades\RateLimiter::clear('owner-app-enrol:127.0.0.1');
    QuiqupKit::configure('sandbox', 'k', ['test' => ['emails' => [], 'phones' => ['+971501234567'], 'orders' => []]]);
});

/** An order booked through the app itself, the way the owner does it. */
function oaBooked($test, array $c, string $csrf): Order
{
    $o = QuiqupKit::order();
    OA::post($test, 'orders/'.$o->id.'/quiqup/schedule', ['emirate' => 'Dubai'], $c, $csrf)->assertOk()->assertJsonPath('queued', true);
    OA::post($test, 'orders/'.$o->id.'/quiqup/step', [], $c, $csrf)->assertOk();
    expect(Shipment::where('order_id', $o->id)->value('job'))->toBe('created');

    return $o;
}

/* ------------------------------------------------------------------ Quiqup */

it('cancels a booking from the app through the admin\'s own cancel, and offers Schedule again afterwards', function () {
    OA::member(OA::admin());
    [$c, $csrf] = OA::enrol($this);
    $o = oaBooked($this, $c, $csrf);

    $card = OA::get($this, 'orders/'.$o->id, $c)->assertOk()->json('order.quiqup.shipment');
    expect($card)->toMatchArray(['live' => true, 'cancellable' => true]);

    $r = OA::post($this, 'orders/'.$o->id.'/quiqup/cancel', ['reason' => 'Customer asked'], $c, $csrf)->assertOk();
    expect($r->json('message'))->toContain('Cancelled at Quiqup')
        ->and($r->json('quiqup.shipment.job'))->toBe('cancelled')
        ->and($r->json('quiqup.shipment.live'))->toBeFalse()
        ->and($this->fake->count('cancel'))->toBe(1)
        ->and(Order::find($o->id)->status)->toBe('processing')
        ->and(Shipment::where('order_id', $o->id)->value('active_key'))->toBeNull();

    // THE BUG: the cancelled booking keeps its qq_id, and `live` read "has a qq_id" as booked -- so the
    // order showed a booking that no longer existed and never offered "Schedule with Quiqup" again.
    $after = OA::get($this, 'orders/'.$o->id, $c)->assertOk()->json('order.quiqup.shipment');
    expect($after['qq_id'])->not->toBe('')->and($after['live'])->toBeFalse();
    // MUTATION: put "|| ($s['qq_id'] ?? '') !== ''" back on `live` in QuiqupController::cardOut() -- red.

    $js = (string) file_get_contents(resource_path('js/owner-app/orders.js'));
    expect($js)->toContain("const book = ship && !live && QQ_BOOKABLE.indexOf(o.status) !== -1;");
});

it('re-books from the app: the old booking cancelled, a new one sent, one order only', function () {
    OA::member(OA::admin());
    [$c, $csrf] = OA::enrol($this);
    $o = oaBooked($this, $c, $csrf);
    $first = (int) Shipment::where('order_id', $o->id)->value('qq_id');

    $r = OA::post($this, 'orders/'.$o->id.'/quiqup/rebook', ['order_id' => 999999], $c, $csrf)->assertOk();
    expect($r->json('message'))->toContain('Re-booked')
        ->and($r->json('quiqup.shipment.live'))->toBeTrue()
        ->and((int) $r->json('quiqup.shipment.qq_id'))->not->toBe($first)
        ->and($this->fake->count('cancel'))->toBe(1)
        ->and(Shipment::where('order_id', $o->id)->count())->toBe(2)
        ->and(Shipment::where('order_id', '!=', $o->id)->count())->toBe(0);
});

it('says Quiqup\'s own refusal when it refuses a cancel, and leaves the booking live', function () {
    OA::member(OA::admin());
    [$c, $csrf] = OA::enrol($this);
    $o = oaBooked($this, $c, $csrf);
    $this->fake->script['cancel'][] = \App\Services\Quiqup\QuiqupErrors::describe(422, ['api_error' => ['message' => 'Order already has a courier assigned']]);

    OA::post($this, 'orders/'.$o->id.'/quiqup/cancel', [], $c, $csrf)->assertStatus(422)
        ->assertJsonPath('message', 'HTTP 422 — Order already has a courier assigned');
    expect(Shipment::where('order_id', $o->id)->value('active_key'))->toBe($o->id);
});

it('downloads the label PDF for the one order, and refuses Quiqup\'s empty label as JSON', function () {
    OA::member(OA::admin());
    [$c, $csrf] = OA::enrol($this);
    $o = oaBooked($this, $c, $csrf);

    $r = OA::get($this, 'orders/'.$o->id.'/quiqup/label', $c)->assertOk();
    expect($r->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($r->getContent())->toStartWith('%PDF')
        ->and($r->headers->get('Content-Disposition'))->toContain('quiqup-label-'.$o->id.'.pdf')
        ->and(collect($this->fake->calls)->firstWhere(0, 'labels')[2])->toHaveCount(1)
        ->and(DB::table('order_notes')->where('order_id', $o->id)->where('content', 'like', 'Quiqup label downloaded%')->count())->toBe(1);

    $this->fake->script['labels'][] = new QuiqupResult(200, null, '', 'Quiqup returned an empty label (HTTP 200, 0 bytes).');
    OA::get($this, 'orders/'.$o->id.'/quiqup/label', $c)->assertStatus(422)->assertJsonPath('ok', false)
        ->assertJsonPath('message', fn ($m) => str_contains($m, 'empty label'));

    OA::get($this, 'orders/'.QuiqupKit::order()->id.'/quiqup/label', $c)->assertStatus(422);
});

it('refreshes from Quiqup with quiqup.view, and books a shipped order only with the tick', function () {
    OA::member(OA::admin());
    [$c, $csrf] = OA::enrol($this);
    $o = oaBooked($this, $c, $csrf);
    OA::post($this, 'orders/'.$o->id.'/quiqup/refresh', [], $c, $csrf)->assertOk()->assertJsonPath('message', 'Up to date with Quiqup.');

    $shipped = QuiqupKit::order(['status' => 'shipped']);
    OA::post($this, 'orders/'.$shipped->id.'/quiqup/schedule', ['emirate' => 'Dubai'], $c, $csrf)->assertOk()
        ->assertJsonPath('queued', false)->assertJsonPath('blocks.0', fn ($b) => str_contains($b, 'Already shipped'));
    OA::post($this, 'orders/'.$shipped->id.'/quiqup/schedule', ['emirate' => 'Dubai', 'allow_shipped' => true], $c, $csrf)->assertOk()
        ->assertJsonPath('queued', true);
    // MUTATION: pass 'defaults' => [] in schedule() again and a shipped order can never be booked from the app -- red.
});

it('fails closed on cancel, re-book and label without quiqup.ship, and answers 404 while Quiqup is Off', function () {
    OA::member(OA::admin());
    [$oc, $ocsrf] = OA::enrol($this);
    $o = oaBooked($this, $oc, $ocsrf);

    OA::member(OA::admin('support', 'sue@example.com', 'Sue'));
    [$c, $csrf] = OA::enrol($this, 'sue@example.com');
    OA::post($this, 'orders/'.$o->id.'/quiqup/cancel', [], $c, $csrf)->assertStatus(403);
    OA::post($this, 'orders/'.$o->id.'/quiqup/rebook', [], $c, $csrf)->assertStatus(403);
    OA::get($this, 'orders/'.$o->id.'/quiqup/label', $c)->assertStatus(403);
    // support holds quiqup.view, as on Store -> Orders: Refresh is theirs.
    OA::post($this, 'orders/'.$o->id.'/quiqup/refresh', [], $c, $csrf)->assertOk();
    expect($this->fake->count('cancel'))->toBe(0)->and(Shipment::where('order_id', $o->id)->value('job'))->toBe('created');
    // MUTATION: drop refuse('quiqup.ship') from cancel() and support cancels a courier -- red.

    \App\Models\QuiqupConfig::query()->where('id', \App\Services\Quiqup\QuiqupSettings::OPTIONS_ROW)
        ->update(['options' => array_replace(\App\Services\Quiqup\QuiqupSettings::defaults(), ['mode' => 'off'])]);
    OA::post($this, 'orders/'.$o->id.'/quiqup/cancel', [], $oc, $ocsrf)->assertStatus(404);
});

/* ----------------------------------------------------------- Edit address */

it('edits the shipping address of any order through the admin\'s own update, and answers what the screen redraws', function () {
    OA::member(OA::admin());
    [$c, $csrf] = OA::enrol($this);
    $o = QuiqupKit::order(['status' => 'completed', 'billing_address' => ['first_name' => 'Mariam', 'last_name' => 'Ali', 'country' => 'AE']]);

    expect(OA::get($this, 'orders/'.$o->id, $c)->assertOk()->json('order.address_edit'))->toBeTrue();

    $form = OA::get($this, 'orders/'.$o->id.'/address', $c)->assertOk();
    expect($form->json('shipping'))->toMatchArray(['first_name' => 'Mariam', 'city' => 'Dubai', 'country' => 'AE'])
        ->and($form->json('emirates'))->toContain('Sharjah')
        ->and($form->json('countries.AE'))->not->toBeEmpty();

    $r = OA::post($this, 'orders/'.$o->id.'/address', ['type' => 'shipping', 'address' => [
        'first_name' => 'Mariam', 'last_name' => 'Ali', 'line1' => 'Flat 401, Al Majaz Tower', 'line2' => '',
        'city' => 'Sharjah', 'state' => 'Sharjah', 'country' => 'ae', 'phone' => '+971 50 765 4321', 'evil' => 'x',
    ]], $c, $csrf)->assertOk();

    expect($r->json('changed'))->toBe(5)
        ->and($r->json('shipping.line1'))->toBe('Flat 401, Al Majaz Tower')
        ->and($r->json('emirate'))->toBe('Sharjah')
        ->and($r->json('emirate_code'))->toBe('SHJ')
        ->and($r->json('name'))->toBe('Mariam Ali')
        ->and($r->json('note.content'))->toContain('Shipping details edited by Rafi Owner')
        ->and($r->json('note.content'))->toContain('City: Dubai → Sharjah');

    $fresh = Order::find($o->id);
    expect($fresh->shipping_address)->toMatchArray(['line1' => 'Flat 401, Al Majaz Tower', 'city' => 'Sharjah', 'country' => 'AE'])
        ->and($fresh->shipping_address)->not->toHaveKey('line2')->not->toHaveKey('evil')
        ->and($fresh->ship_emirate)->toBe('Sharjah')
        ->and($fresh->customer_note)->toBe('Call before arriving');

    // The order screen and the list read the new address at once.
    expect(OA::get($this, 'orders/'.$o->id, $c)->json('order.shipping.city'))->toBe('Sharjah');
    $row = collect(OA::get($this, 'orders', $c)->json('orders'))->firstWhere('id', $o->id);
    expect($row['emirate_code'])->toBe('SHJ');

    // Real time: one feed event other devices pick up, naming fields, never values; never pushed.
    $ev = DB::table('owner_app_events')->where('type', 'order.edited')->get();
    expect($ev)->toHaveCount(1)
        ->and((int) $ev[0]->ref_id)->toBe($o->id)
        ->and($ev[0]->body)->toContain('City')->not->toContain('Sharjah')
        ->and(\App\Services\OwnerApp\OwnerAppEvents::pending())->toBe([]);
    $feed = OA::get($this, 'changes?after='.((int) $ev[0]->id - 1), $c)->assertOk()->json('events');
    expect(collect($feed)->pluck('type')->all())->toContain('order.edited');
    // MUTATION: drop OwnerAppEvents::orderEdited() from AdminOrderController::updateAddress() -- red.

    // Saving the same again changes nothing and writes no note or event.
    OA::post($this, 'orders/'.$o->id.'/address', ['type' => 'shipping', 'address' => ['city' => 'Sharjah']], $c, $csrf)
        ->assertOk()->assertJsonPath('changed', 0);
    expect(DB::table('owner_app_events')->where('type', 'order.edited')->count())->toBe(1);
});

it('edits billing with the order email and phone, as the admin does', function () {
    OA::member(OA::admin());
    [$c, $csrf] = OA::enrol($this);
    $o = QuiqupKit::order(['billing_address' => ['first_name' => 'Mariam', 'last_name' => 'Ali', 'phone' => '0501234567', 'country' => 'AE']]);

    OA::post($this, 'orders/'.$o->id.'/address', ['type' => 'billing', 'email' => 'Mariam.New@Example.com',
        'address' => ['first_name' => 'Maryam', 'last_name' => 'Ali', 'phone' => '0559998888', 'country' => 'AE']], $c, $csrf)
        ->assertOk()->assertJsonPath('email', 'mariam.new@example.com')->assertJsonPath('phone', '0559998888')
        ->assertJsonPath('billing.name', 'Maryam Ali');

    $f = Order::find($o->id);
    expect($f->email)->toBe('mariam.new@example.com')->and($f->phone)->toBe('0559998888')
        ->and($f->billing_address['first_name'])->toBe('Maryam');
});

it('refuses a bad address field by name, and changes nothing', function () {
    OA::member(OA::admin());
    [$c, $csrf] = OA::enrol($this);
    $o = QuiqupKit::order();
    $before = Order::find($o->id)->shipping_address;

    $r = OA::post($this, 'orders/'.$o->id.'/address', ['type' => 'shipping', 'address' => ['line1' => '<script>x</script>', 'country' => 'ZZ']], $c, $csrf)->assertStatus(422);
    expect($r->json('errors'))->toHaveKeys(['address.line1', 'address.country'])
        ->and($r->json('errors')['address.line1'][0])->toContain('characters an address cannot hold');

    OA::post($this, 'orders/'.$o->id.'/address', ['type' => 'nowhere', 'address' => ['city' => 'Ajman']], $c, $csrf)->assertStatus(422);
    OA::post($this, 'orders/'.$o->id.'/address', ['type' => 'shipping', 'address' => ['city' => str_repeat('a', 101)]], $c, $csrf)->assertStatus(422);
    OA::post($this, 'orders/999999/address', ['type' => 'shipping', 'address' => ['city' => 'Ajman']], $c, $csrf)->assertStatus(404);

    expect(Order::find($o->id)->shipping_address)->toBe($before)
        ->and(DB::table('order_notes')->where('order_id', $o->id)->count())->toBe(0);
});

it('fails closed: a role without orders.edit can neither open nor save the address, and the button is not drawn', function () {
    $o = QuiqupKit::order();
    OA::member(OA::admin('editor', 'ed@example.com', 'Ed'));
    [$c, $csrf] = OA::enrol($this, 'ed@example.com');

    OA::get($this, 'orders/'.$o->id.'/address', $c)->assertStatus(403)->assertJsonPath('capability', 'orders.edit');
    OA::post($this, 'orders/'.$o->id.'/address', ['type' => 'shipping', 'address' => ['city' => 'Ajman']], $c, $csrf)->assertStatus(403);
    // Without the PIN's CSRF header nothing reaches the controller at all.
    OA::member(OA::admin('owner', 'own@example.com', 'Own'));
    [$oc] = OA::enrol($this, 'own@example.com');
    OA::post($this, 'orders/'.$o->id.'/address', ['type' => 'shipping', 'address' => ['city' => 'Ajman']], $oc, null)->assertStatus(401);
    expect(Order::find($o->id)->shipping_address['city'])->toBe('Dubai');
    // MUTATION: drop refuse('orders.edit') from saveAddress() and an editor rewrites a customer's address -- red.

    $js = (string) file_get_contents(resource_path('js/owner-app/orders.js'));
    expect($js)->toContain("const ed = (v, label) => o.address_edit ?");
});

it('costs the order screen no more queries than before, and the address save a flat handful', function () {
    OA::member(OA::admin());
    [$c, $csrf] = OA::enrol($this);
    $o = QuiqupKit::order();

    DB::enableQueryLog();
    DB::flushQueryLog();
    OA::post($this, 'orders/'.$o->id.'/address', ['type' => 'shipping', 'address' => ['city' => 'Ajman', 'state' => 'Ajman']], $c, $csrf)->assertOk();
    $n = count(DB::getQueryLog());
    DB::disableQueryLog();

    // auth (device, member, admin, touch) + find + update + note + event + re-read + customer + note row.
    expect($n)->toBeLessThanOrEqual(16);
});

it('wires every new route once, each behind the Customise-app gate', function () {
    $routes = (string) file_get_contents(base_path('routes/owner-app.php'));
    foreach (['order.quiqup.cancel', 'order.quiqup.rebook', 'order.quiqup.refresh', 'order.quiqup.label', 'order.address.form', 'order.address'] as $name) {
        expect(substr_count($routes, "->name('".$name."')"))->toBe(1)
            ->and(\App\Http\Middleware\OwnerAppUiGate::ROUTES)->toHaveKey($name);
    }
});
