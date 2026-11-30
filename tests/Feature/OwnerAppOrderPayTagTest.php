<?php

declare(strict_types=1);

/*
 * (30 Nov 2026) "in the owner app, on order list, i want to mention COD / PAID so i can be clear which orders are cod
 * and paid". Each list row carries a fixed tag: cod / paid / unpaid, none for refunded or cancelled, and null where the
 * row has no paid_at column (customer history, dashboard), so nothing shows there. The script prints a constant word
 * per tag, never a server string. Mutation: drop the cod branch in payTag() and the first line is red.
 */

use App\Http\Controllers\OwnerApp\OrdersController;

it('tags cash on delivery, paid, unpaid, and leaves refunded/cancelled and history rows bare', function () {
    expect(OrdersController::payTag('cod', 'processing', null))->toBe('cod')
        ->and(OrdersController::payTag('COD', 'completed', '2026-11-30 10:00:00'))->toBe('cod')
        ->and(OrdersController::payTag('tabby', 'processing', null))->toBe('paid')
        ->and(OrdersController::payTag('stripe', 'onhold', '2026-11-30 10:00:00'))->toBe('paid')
        ->and(OrdersController::payTag('tamara', 'pending', null))->toBe('unpaid')
        ->and(OrdersController::payTag('stripe', 'failed', null))->toBe('unpaid')
        ->and(OrdersController::payTag('stripe', 'refunded', null))->toBeNull()
        ->and(OrdersController::payTag('stripe', 'cancelled', null))->toBeNull();

    $row = (object) ['id' => 1, 'order_number' => '1', 'status' => 'pending', 'total' => 100, 'payment_method' => 'cod', 'payment_method_title' => 'Cash on delivery', 'billing_address' => '{}', 'c_name' => 'A', 'created_at' => '2026-11-30 10:00:00'];
    expect(OrdersController::row($row)['pay_tag'])->toBeNull();
    $row->paid_at = null;
    expect(OrdersController::row($row)['pay_tag'])->toBe('cod');

    $js = file_get_contents(resource_path('js/owner-app/orders.js'));
    expect($js)->toContain("const PAY_TAG = { cod: 'COD', paid: 'PAID', unpaid: 'UNPAID' };")
        ->and($js)->toContain("<b>' + payTag(o.pay_tag) + esc(o.total_display)");
});
