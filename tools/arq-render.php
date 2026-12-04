<?php
// (4 Dec 2026) Preview of "Ask to confirm address": puts the owner's example address (order #57034, Fatima, Villa 30,
// 14b St, Dubai) on preview order 33445 and renders the email in English and Arabic into docs/lane-arq/.
// Run inside the preview's env:  php artisan tinker --execute="require 'tools/arq-render.php';"
use App\Mail\OrderAddressRequest;
use App\Models\Order;
use App\Support\OrderLocale;

$o = Order::where('order_number', '33445')->firstOrFail();
$a = ['first_name' => 'fatima', 'last_name' => 'Alsuwaidi', 'line1' => 'Villa 30', 'line2' => '14b St', 'city' => 'Dubai', 'state' => 'Dubai', 'country' => 'AE', 'phone' => '566661007'];
$o->forceFill(['email' => 'fatima.alsuwaidi@example.com', 'phone' => '566661007', 'billing_address' => $a, 'shipping_address' => $a, 'address_request_sent_at' => null, 'address_updated_at' => null])->save();
$out = base_path('docs/lane-arq');
file_put_contents($out.'/email-en.html', (string) OrderLocale::render($o, fn () => (new OrderAddressRequest($o))->render()));
$ar = $o->replicate(); $ar->id = $o->id; $ar->locale = 'ar';
file_put_contents($out.'/email-ar.html', (string) OrderLocale::render($ar, fn () => (new OrderAddressRequest($ar))->render()));
echo 'subject: '.(new OrderAddressRequest($o))->envelope()->subject."\nlink: ".App\Support\OrderLinks::addressUrl($o)."\n";
