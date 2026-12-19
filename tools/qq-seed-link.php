<?php
// Preview only (tools/qq-match-shots.cjs, 2.60.729): three Shipped orders and four Quiqdash bookings since Live.
use App\Models\Order; use App\Models\QuiqupConfig; use App\Services\Quiqup\QuiqupSettings;
$s = app(QuiqupSettings::class);
QuiqupConfig::query()->updateOrCreate(['id' => 'live'], ['active' => true, 'secrets' => ['api_key' => 'qq_live_preview_key_1234', 'webhook_secret' => 'x', 'url_secret' => 'y']]);
$o = $s->options(); $o['mode'] = 'live'; $o['match_last'] = [];
$o['mode_log'][] = ['at' => now()->subDays(2)->toIso8601String(), 'by' => 'Rafi', 'from' => 'testing', 'to' => 'live'];
QuiqupConfig::query()->where('id', QuiqupSettings::OPTIONS_ROW)->update(['options' => $o]);
$ord = Order::query()->orderBy('id')->limit(3)->get();
foreach ($ord as $x) { $x->forceFill(['status' => 'shipped', 'created_at' => now()->subDay()])->save(); }
$ord[0]->forceFill(['order_number' => '57170'])->save();
$ord[1]->forceFill(['phone' => '0507771234'])->save();
$t = now()->subHours(3)->utc()->format('Y-m-d\TH:i:s\Z');
$item = fn ($id, $st, $ref, $ph) => ['id' => $id, 'uuid' => (string) \Illuminate\Support\Str::uuid(), 'state' => $st, 'state_updated_at' => $t, 'created_at' => $t,
  'partner_order_id' => $ref, 'kind' => 'partner_next_day', 'payment_mode' => 'paid_on_delivery', 'tracking_url' => 'https://track-parcel.quiqup.com/p' . $id, 'destination' => ['contact_phone' => $ph]];
file_put_contents(dirname(__DIR__) . '/storage/framework/testing/lane-qq-preview/qq-delivered.json', json_encode([
  $item(10005101, 'out_for_delivery', '57170', '0501112222'), $item(10005102, 'delivery_complete', '', '+971507771234'),
  $item(10005103, 'ready_for_collection', $ord[2]->order_number, '0509990000'), $item(10005104, 'in_transit', 'MANUAL-7', '0529990000'),
]));
echo "ok\n";
