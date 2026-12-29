<?php
/*
 * 2.60.736 preview (after tools/qq-seed.php): an owner-app member for the
 * preview owner (PIN 482613) and one order booked with Quiqup and still
 * cancellable, so the Delivery card shows Refresh / Label / Re-book / Cancel.
 * Run with the preview's env: php artisan tinker tools/oa-addr-seed.php
 */

use App\Models\AdminUser;
use App\Models\Order;
use Illuminate\Support\Facades\DB;

\App\Services\OwnerApp\OwnerAppPath::ensure();
$owner = AdminUser::where('email', 'owner@preview.test')->firstOrFail();
DB::table('owner_app_members')->updateOrInsert(['admin_user_id' => $owner->id], [
    'enabled' => true, 'pin_hash' => \Illuminate\Support\Facades\Hash::make('482613'), 'pin_length' => 6,
    'pin_set_at' => now(), 'created_at' => now(), 'updated_at' => now(),
]);

$o = Order::where('order_number', 'KBB-56203')->firstOrFail();
// A re-run puts back what the shot run changed: the edited address and the cancelled booking.
$e = Order::where('order_number', 'KBB-56201')->firstOrFail();
$e->forceFill(['shipping_address' => array_merge($e->shipping_address, ['line1' => 'Villa 12, Street 5', 'city' => 'Dubai', 'state' => 'Dubai']), 'ship_emirate' => 'Dubai'])->save();
\App\Models\Shipment::where('order_id', $o->id)->where('generation', '>', 0)->delete();
\App\Models\Shipment::updateOrCreate(['order_id' => $o->id], [
    'env' => 'sandbox', 'generation' => 0, 'test' => true, 'request_uuid' => \App\Services\Quiqup\OrderDraft::requestUuid('sandbox', $o->id, 0),
    'active_key' => $o->id, 'qq_id' => 10004311, 'qq_uuid' => '00000000-0000-4000-8000-000000004311',
    'tracking_url' => 'https://track-parcel.quiqup.com/00000000-0000-4000-8000-000000004311', 'service_kind' => 'partner_next_day',
    'payment_mode' => 'paid_on_delivery', 'cod_fils' => 9900, 'parcels' => 1, 'job' => 'created', 'state' => 'ready_for_collection',
    'state_at' => now()->subHour(), 'created_by' => 'Preview Owner',
]);

echo 'oa seed done; app at /' . \App\Services\OwnerApp\OwnerAppPath::current() . ' order ' . $o->id . "\n";
