<?php

declare(strict_types=1);

use App\Models\Order;

/*
 * THE ORDER-RECEIVED PAGE'S ADDRESS CHECK (the owner, 3 Dec 2026): "mostly people do apple pay etc, and the addresses
 * are absolutely wrong, so we always need to call ... i want prominent option to review the shipping address, and
 * upon click 'Edit' or 'Update Address' the fields should display and edit the address instantly on the same page
 * with message 'You're all set now'."
 *
 * Pins: the card shows for a paid-method order and never for cash on delivery; the browser that placed the order
 * corrects the address in one request and the team sees an order note; a stranger, a COD order, a shipped order and
 * an emirate that is not one get nothing written. Mutations on the cases.
 */
function oacOrder(array $over = []): Order
{
    static $n = 0;
    $n++;
    $addr = ['first_name' => 'Aisha', 'last_name' => 'Khan', 'line1' => 'Old Tower 1', 'line2' => '', 'city' => 'Dubai',
        'state' => 'Dubai', 'country' => 'AE', 'phone' => '+971500000000'];

    return Order::create(array_merge([
        'order_number' => 'OAC'.str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'email' => 'buyer@example.com',
        'status' => 'processing', 'currency' => 'AED', 'subtotal' => 10000, 'discount_total' => 0, 'shipping_total' => 0,
        'fee_total' => 0, 'tax_total' => 0, 'gift_fee' => 0, 'total' => 10000, 'shipping_method' => 'Standard delivery',
        'payment_method' => 'stripe', 'payment_method_title' => 'Apple Pay', 'paid_at' => now(),
        'billing_address' => $addr, 'shipping_address' => $addr,
    ], $over));
}

function oacPost(Order $o, array $fields, bool $mine = true)
{
    $t = $mine ? test()->withSession(['kbb_last_order' => $o->order_number]) : test()->withSession([]);

    return $t->postJson('/checkout/success/address', array_merge(['order' => $o->order_number], $fields));
}

it('shows the check on a paid order’s thank-you page, and never on cash on delivery', function () {
    // MUTATION: drop the @include in checkout-success and the first expectation is red.
    $paid = oacOrder();
    $html = test()->withSession(['kbb_last_order' => $paid->order_number])->get('/checkout/success?order='.$paid->order_number)->assertOk()->getContent();
    expect(substr_count($html, 'id="kbb-addr-check"'))->toBe(1)
        ->and($html)->toContain('Please check your delivery address')
        ->and($html)->toContain('Edit address')
        ->and($html)->toContain('<span>Old Tower 1</span>')
        ->and($html)->toContain(' data-ac-mirror>');

    $cod = oacOrder(['payment_method' => 'cod', 'payment_method_title' => 'Cash on delivery', 'paid_at' => null]);
    $html = test()->withSession(['kbb_last_order' => $cod->order_number])->get('/checkout/success?order='.$cod->order_number)->assertOk()->getContent();
    expect($html)->not->toContain('kbb-addr-check')->not->toContain('data-ac-mirror');
});

it('saves the corrected address for the browser that placed the order, with a note for the team', function () {
    // MUTATION: drop the save in OrderAddressController::update() and the stored line1 stays "Old Tower 1".
    $o = oacOrder();
    oacPost($o, ['line1' => 'Villa 7, Street 12', 'line2' => 'Al Barsha 2', 'state' => 'Dubai', 'phone' => '+971 55 123 4567'])
        ->assertOk()->assertJsonPath('ok', true)
        ->assertJsonPath('lines', ['Aisha Khan', 'Villa 7, Street 12', 'Al Barsha 2', 'Dubai', '+971 55 123 4567'])
        ->assertJsonPath('message', 'You’re all set now! We’ll deliver to this address.');

    $o->refresh();
    expect($o->shipping_address['line1'])->toBe('Villa 7, Street 12')
        ->and($o->shipping_address['line2'])->toBe('Al Barsha 2')
        ->and($o->shipping_address['city'])->toBe('Dubai')
        ->and($o->shipping_address['phone'])->toBe('+971 55 123 4567')
        ->and($o->billing_address['line1'])->toBe('Old Tower 1')
        ->and($o->notes()->latest('id')->value('content'))->toContain('Was: Old Tower 1')->toContain('Now: Villa 7, Street 12');

    // an emirate written another way is stored as the list's own name
    oacPost($o, ['line1' => 'Villa 7', 'state' => 'sharjah', 'phone' => '0501234567'])->assertOk();
    expect($o->fresh()->shipping_address['state'])->toBe('Sharjah');
});

it('writes nothing for a stranger, a cash-on-delivery or shipped order, or an emirate that is not one', function () {
    // MUTATION: drop the mayViewOrder() check and the stranger's address lands.
    $o = oacOrder();
    oacPost($o, ['line1' => 'Hacked', 'state' => 'Dubai', 'phone' => '+971500000001'], mine: false)->assertNotFound();

    $cod = oacOrder(['payment_method' => 'cod', 'paid_at' => null]);
    oacPost($cod, ['line1' => 'X', 'state' => 'Dubai', 'phone' => '+971500000001'])->assertNotFound();

    $gone = oacOrder(['status' => 'shipped']);
    oacPost($gone, ['line1' => 'X', 'state' => 'Dubai', 'phone' => '+971500000001'])->assertNotFound();

    oacPost($o, ['line1' => 'X', 'state' => 'Atlantis', 'phone' => '+971500000001'])->assertStatus(422);
    oacPost($o, ['line1' => '', 'state' => 'Dubai', 'phone' => '+971500000001'])->assertStatus(422);
    oacPost($o, ['line1' => 'X', 'state' => 'Dubai', 'phone' => '12'])->assertStatus(422);
    oacPost(oacOrder(['order_number' => 'NOPE1']), ['line1' => 'X'], mine: false)->assertNotFound();

    expect($o->fresh()->shipping_address['line1'])->toBe('Old Tower 1')
        ->and($cod->fresh()->shipping_address['line1'])->toBe('Old Tower 1')
        ->and($gone->fresh()->shipping_address['line1'])->toBe('Old Tower 1');
});

it('prints the address escaped and is wired exactly once', function () {
    $o = oacOrder(['shipping_address' => ['first_name' => '<b>A</b>', 'line1' => '<img src=x onerror=alert(1)>', 'state' => 'Dubai', 'city' => 'Dubai', 'country' => 'AE', 'phone' => '+971500000000']]);
    $html = test()->withSession(['kbb_last_order' => $o->order_number])->get('/checkout/success?order='.$o->order_number)->getContent();
    expect($html)->not->toContain('<img src=x onerror')->toContain('&lt;img src=x onerror=alert(1)&gt;');
    expect(substr_count(file_get_contents(base_path('routes/web.php')), "require __DIR__.'/order-address.php';"))->toBe(1);
});
