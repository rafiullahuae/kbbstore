<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Tests\Support\OrdersAdminRoutes;
use Tests\Support\OwnerAppRoutes as OA;

/*
 * A TAB FOR CORRECTED ORDERS (the owner, 14 Dec 2026): "i want seperate tag on orders page, where i can see all those
 * orders who update their phone or address. also in the owner app."
 *
 * Before this, a corrected order was only tinted among every other order: to find them all the owner scrolled the
 * whole list. Now Orders has a "Phone / address updated" chip and the owner app an "Updated" chip, each counted in
 * the chips' own grouped statement (no extra query) and listing exactly the orders with either timestamp.
 */
beforeEach(function () {
    OA::wire($this->app);
    \Illuminate\Support\Facades\RateLimiter::clear('owner-app-pin:127.0.0.1');
    \Illuminate\Support\Facades\RateLimiter::clear('owner-app-enrol:127.0.0.1');
    OA::member(OA::admin());
});

function outOrder(array $over = []): Order
{
    static $n = 0;
    $n++;
    $addr = ['first_name' => 'Aisha', 'last_name' => 'Khan', 'line1' => 'Tower 1', 'city' => 'Dubai', 'state' => 'Dubai', 'country' => 'AE', 'phone' => '+971500000000'];

    return Order::create(array_merge([
        'order_number' => 'OUT'.str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'email' => 'buyer@example.com',
        'phone' => '+971500000000', 'status' => 'processing', 'currency' => 'AED', 'subtotal' => 10000, 'total' => 10000,
        'payment_method' => 'cod', 'payment_method_title' => 'Cash on delivery',
        'billing_address' => $addr, 'shipping_address' => $addr,
    ], $over));
}

/** @return array{0: Order, 1: Order, 2: Order, 3: Order} plain, phone, address, both (one of them shipped) */
function outSet(): array
{
    return [outOrder(), outOrder(['phone_updated_at' => now()]), outOrder(['address_updated_at' => now(), 'status' => 'shipped']),
        outOrder(['phone_updated_at' => now(), 'address_updated_at' => now()])];
}

it('lists only the corrected orders under the admin chip, counts them, and costs the list no query', function () {
    // MUTATION: drop the UPDATED branch of applyFilter() -> "updated" is read as a literal status and lists nothing;
    // drop $counts[self::UPDATED] -> the count is missing.
    OrdersAdminRoutes::wire(app());
    test()->actingAs(AdminUser::create(['name' => 'Out', 'email' => 'out-'.uniqid().'@example.test',
        'password' => 'secret-secret', 'role' => 'owner']), 'admin');
    [$plain, $phone, $addr, $both] = outSet();

    test()->getJson('/admin-api/orders-list')->assertOk();   // warm up whatever the first request reads once
    DB::enableQueryLog();
    $all = test()->getJson('/admin-api/orders-list')->assertOk();
    $before = count(DB::getQueryLog());
    DB::flushQueryLog();
    $upd = test()->getJson('/admin-api/orders-list?filter=updated')->assertOk();
    $after = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($all->json('counts.updated'))->toBe(3)
        ->and($all->json('counts.all'))->toBe(4)                        // the chip overlaps the statuses, it adds no order
        ->and(collect($upd->json('orders'))->pluck('id')->sort()->values()->all())->toBe([$phone->id, $addr->id, $both->id])
        ->and($upd->json('summary.orders'))->toBe(3)
        ->and($after)->toBeLessThanOrEqual($before);

    // the console draws the chip once, from the count
    $app = file_get_contents(resource_path('views/admin/app.blade.php'));
    expect(substr_count($app, "chips.push(['updated', 'Phone / address updated'])"))->toBe(1);
});

it('lists only the corrected orders under the owner app "Updated" chip, with the count beside it', function () {
    // MUTATION: drop the ->when($status === self::UPDATED ...) in OwnerApp\OrdersController::listing() -> every order
    // is listed under "Updated".
    [$c] = OA::enrol($this);
    [$plain, $phone, $addr, $both] = outSet();

    $all = OA::get($this, 'orders', $c)->assertOk();
    $upd = OA::get($this, 'orders?status=updated', $c)->assertOk();

    expect($all->json('counts.updated'))->toBe(3)
        ->and($all->json('counts.processing'))->toBe(3)
        ->and(collect($upd->json('orders'))->pluck('id')->sort()->values()->all())->toBe([$phone->id, $addr->id, $both->id]);

    $js = file_get_contents(resource_path('js/owner-app/orders.js'));
    expect(substr_count($js, "['updated', 'Updated']"))->toBe(1)
        // "All" adds up the statuses only; "updated" overlaps them
        ->and($js)->toContain("k === 'updated' ? a : a + n");
});
