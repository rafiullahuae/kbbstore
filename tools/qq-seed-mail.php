<?php
// Preview only: one Shipped order with a live Quiqup parcel (out for delivery), and its shipped email rendered before/after.
use App\Models\Order; use App\Models\Shipment;
$o = Order::query()->orderBy('id')->first();
$o->forceFill(['status' => 'shipped', 'order_number' => '57170', 'ship_state' => 'out_for_delivery'])->save();
Shipment::query()->where('order_id', $o->id)->delete();
$out = dirname(__DIR__) . '/storage/qq-logs';
file_put_contents("$out/mail-before.html", (new App\Mail\OrderStatusChanged($o->fresh(), 'shipped'))->render());
$s = new Shipment(); $s->forceFill(['order_id' => $o->id, 'env' => 'live', 'request_uuid' => (string) Str::uuid(), 'active_key' => $o->id, 'job' => 'created',
  'qq_id' => 10005101, 'qq_uuid' => (string) Str::uuid(), 'state' => 'out_for_delivery', 'state_at' => now()->subHour(),
  'tracking_url' => 'https://track-parcel.quiqup.com/3f9c2a7e-5b1d-4c8e-9a6f-2d7e1b4c8a90', 'created_by' => 'preview', 'service_kind' => 'partner_next_day', 'payment_mode' => 'pre_paid'])->save();
foreach ([['ready_for_collection', 5], ['collected', 3], ['out_for_delivery', 1]] as [$st, $h]) {
  DB::table('shipment_events')->insert(['shipment_id' => $s->id, 'state' => $st, 'state_at' => now()->subHours($h), 'source' => 'webhook', 'applied_at' => now()]);
}
file_put_contents("$out/mail-after.html", (new App\Mail\OrderStatusChanged($o->fresh(), 'shipped'))->render());
file_put_contents("$out/mail-after.txt", view('emails.order-status-text', (new App\Mail\OrderStatusChanged($o->fresh(), 'shipped'))->content()->with + ['order' => (new App\Mail\OrderStatusChanged($o->fresh(), 'shipped'))->order])->render());
echo "order {$o->order_number} email {$o->email}\n";
