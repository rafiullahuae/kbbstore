<?php
// (3 Dec 2026) order-received address check preview: the fg shop, plus a customer who owns a paid Apple Pay order.
require __DIR__.'/fg-seed.php';
$c = \App\Models\Customer::create(['email' => 'aisha@example.com', 'name' => 'Aisha Khan', 'password' => 'preview-pass-123']);
$o = \App\Models\Order::query()->where('payment_method', 'stripe')->where('status', 'processing')->orderByDesc('id')->first();
$o->forceFill(['customer_id' => $c->id, 'payment_method_title' => 'Apple Pay', 'paid_at' => now(),
    'shipping_address' => ['first_name' => 'Aisha', 'last_name' => 'Khan', 'line1' => 'Office 1402, Old Tower', 'line2' => 'Business Bay',
        'city' => 'Abu Dhabi', 'state' => 'Abu Dhabi', 'country' => 'AE', 'phone' => '+971500000000']])->save();
file_put_contents(storage_path('framework/testing/oac-order.txt'), (string) $o->order_number);
