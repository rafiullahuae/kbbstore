<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\Order;
use Tests\Support\OrdersAdminRoutes;
use Tests\Support\OwnerAppRoutes as OA;

/*
 * HIGHLIGHT AN ORDER THE CUSTOMER CORRECTED (the owner, 3 Dec 2026): "if user update their phone number, then that
 * order must be slightly highlighted in the list to identify, and also i need the same feature for Address update
 * too." The phone has been recorded since the "Update my number" page (orders.phone_updated_at); the address is
 * new (orders.address_updated_at, written by the order-received page's address check).
 *
 * Before this, both lists drew a corrected order exactly like any other, so the team still rang the customer.
 * MUTATIONS on each case.
 */
beforeEach(function () {
    OA::wire($this->app);
    \Illuminate\Support\Facades\RateLimiter::clear('owner-app-pin:127.0.0.1');
    \Illuminate\Support\Facades\RateLimiter::clear('owner-app-enrol:127.0.0.1');
    OA::member(OA::admin());
});

function ouhOrder(array $over = []): Order
{
    static $n = 0;
    $n++;
    $addr = ['first_name' => 'Aisha', 'last_name' => 'Khan', 'line1' => 'Old Tower 1', 'line2' => '', 'city' => 'Dubai',
        'state' => 'Dubai', 'country' => 'AE', 'phone' => '+971500000000'];

    return Order::create(array_merge([
        'order_number' => 'OUH'.str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'email' => 'buyer@example.com',
        'phone' => '+971500000000', 'status' => 'processing', 'currency' => 'AED', 'subtotal' => 10000, 'total' => 10000,
        'payment_method' => 'stripe', 'payment_method_title' => 'Apple Pay', 'paid_at' => now(),
        'billing_address' => $addr, 'shipping_address' => $addr,
    ], $over));
}

it('marks the address, and the phone only when it changed, when the customer corrects the delivery address', function () {
    // MUTATION: drop "$order->address_updated_at = now()" in OrderAddressController and the first expectation is red;
    // drop the phone branch and the second order keeps +971500000000 with no phone_updated_at.
    $same = ouhOrder();
    test()->withSession(['kbb_last_order' => $same->order_number])->postJson('/checkout/success/address',
        ['order' => $same->order_number, 'line1' => 'Villa 7', 'state' => 'Dubai', 'phone' => '050 000 0000'])->assertOk();
    $same->refresh();
    expect($same->address_updated_at)->not->toBeNull()
        ->and($same->phone_updated_at)->toBeNull()            // the same number, written another way
        ->and($same->phone)->toBe('+971500000000');

    $new = ouhOrder();
    test()->withSession(['kbb_last_order' => $new->order_number])->postJson('/checkout/success/address',
        ['order' => $new->order_number, 'line1' => 'Villa 7', 'state' => 'Dubai', 'phone' => '+971 55 123 4567'])->assertOk();
    $new->refresh();
    expect($new->phone_updated_at)->not->toBeNull()
        ->and($new->phone)->toBe('+971551234567')
        ->and($new->billing_address['phone'])->toBe('+971551234567')
        ->and($new->billing_address['line1'])->toBe('Old Tower 1');
});

it('flags corrected orders on the admin list and names the address update on the order screen', function () {
    // MUTATION: drop 'phone_updated' / 'address_updated' from OrdersApiController::rowToApi() and this is red.
    OrdersAdminRoutes::wire(app());
    test()->actingAs(AdminUser::create(['name' => 'Ouh', 'email' => 'ouh-'.uniqid().'@example.test',
        'password' => 'secret-secret', 'role' => 'owner']), 'admin');
    $plain = ouhOrder();
    $phone = ouhOrder(['phone_updated_at' => now()]);
    $addr = ouhOrder(['address_updated_at' => now()]);

    $rows = collect(test()->getJson('/admin-api/orders-list')->assertOk()->json('orders'))->keyBy('id');
    expect([$rows[$plain->id]['phone_updated'], $rows[$plain->id]['address_updated']])->toBe([false, false])
        ->and([$rows[$phone->id]['phone_updated'], $rows[$phone->id]['address_updated']])->toBe([true, false])
        ->and([$rows[$addr->id]['phone_updated'], $rows[$addr->id]['address_updated']])->toBe([false, true]);

    expect(test()->getJson('/admin-api/orders/'.$addr->id.'/detail')->assertOk()->json('address_updated_label'))->not->toBe('')
        ->and(test()->getJson('/admin-api/orders/'.$plain->id.'/detail')->assertOk()->json('address_updated_label'))->toBe('');

    // the console draws the tint and the two chips, once each, from those booleans
    $app = file_get_contents(resource_path('views/admin/app.blade.php'));
    expect(substr_count($app, "(o.phone_updated || o.address_updated ? ' data-olupd' : '')"))->toBe(1)
        ->and(substr_count($app, "'tr.olrow[data-olupd]>td{background:#fff8e6}'"))->toBe(1)
        ->and($app)->toContain('Address updated by customer · ');
});

it('flags corrected orders on the owner app list', function () {
    // MUTATION: drop the two keys from OwnerApp\OrdersController::row() and this is red.
    [$c] = OA::enrol($this);
    $plain = ouhOrder();
    $both = ouhOrder(['phone_updated_at' => now(), 'address_updated_at' => now()]);
    $rows = collect(OA::get($this, 'orders', $c)->assertOk()->json('orders'))->keyBy('id');
    expect([$rows[$plain->id]['phone_updated'], $rows[$plain->id]['address_updated']])->toBe([false, false])
        ->and([$rows[$both->id]['phone_updated'], $rows[$both->id]['address_updated']])->toBe([true, true]);

    $js = file_get_contents(resource_path('js/owner-app/orders.js'));
    expect(substr_count($js, "(o.phone_updated || o.address_updated ? ' upd' : '')"))->toBe(1)
        ->and(file_get_contents(resource_path('css/owner-app/owner-app.css')))->toContain('.row.ord.upd {');
});
