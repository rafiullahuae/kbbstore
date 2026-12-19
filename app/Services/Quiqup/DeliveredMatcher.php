<?php

declare(strict_types=1);

namespace App\Services\Quiqup;

use App\Models\Order;
use App\Models\OrderNote;
use App\Models\Shipment;
use App\Services\Orders\OrderStatus;
use App\Support\UaePhone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Delivered at Quiqup, still open on the website (owner, 19 Dec 2026): "when i
 * put the status manually as shipped, and it's completed in quiqup, then it
 * should also complete in the website too ... comparing with quiqup, by order
 * number, by phone ... from the moment i made the quiqup live".
 *
 * A booking made from the website already completes its order (ShipmentSync).
 * This is for the ones booked straight in Quiqdash: the website has no
 * shipment row for them, so nothing ever told it they were delivered.
 *
 * One GET /orders page per 100 delivered Quiqup orders, filtered to
 * delivery_complete, from the day Quiqup went Live; every call counts against
 * QuiqupPoller's hourly ceiling. Then each one is matched to ONE website order:
 *
 *   1. by order number: Quiqup's partner_order_id, digits compared, so
 *      "57172", "#57172" and "KBB-57172" are the same order. An order that is
 *      processing, on hold or shipped.
 *   2. otherwise by phone (UAE numbers compared in +971 form), and then ONLY
 *      an order the owner marked Shipped -- his own signal that it went with
 *      Quiqup -- and only when exactly one shipped order has that phone. Two
 *      or more is "check by hand", never a guess: a customer's next order,
 *      still processing, must not be completed by the parcel before it.
 *
 * A match is linked (a shipment row, so the row shows the green truck and the
 * tick and the Delivery card shows the Quiqup number) and moved to Completed
 * the way ShipmentSync moves it: OrderStatus::moveTo(), by "Quiqup", with an
 * order note saying how it was matched.
 */
final class DeliveredMatcher
{
    public const MAX_PAGES = 5;

    /** Statuses a delivered parcel may complete (ShipmentSync::forward to 'completed'). */
    private const OPEN = ['processing', 'onhold', 'shipped'];

    public function __construct(
        private QuiqupClient $client,
        private QuiqupSettings $settings,
        private QuiqupPoller $poller,
    ) {}

    /** When Store -> Quiqup was last switched to Live, from its own mode log. */
    public function liveSince(): ?CarbonImmutable
    {
        $at = null;
        foreach ((array) ($this->settings->options()['mode_log'] ?? []) as $e) {
            if (is_array($e) && ($e['to'] ?? null) === 'live' && is_string($e['at'] ?? null)) {
                $at = CarbonImmutable::parse($e['at']);
            }
        }

        return $at;
    }

    /**
     * @return array{ok: bool, message: string, since: ?string, read: int, calls: int,
     *   matched: list<array<string,mixed>>, done: list<array<string,mixed>>, already: int, linked: int,
     *   check: list<array<string,mixed>>, unmatched: list<array<string,mixed>>}
     */
    public function run(bool $apply, int $maxPages = self::MAX_PAGES): array
    {
        $out = ['ok' => false, 'message' => '', 'since' => null, 'read' => 0, 'calls' => 0, 'matched' => [], 'done' => [], 'already' => 0, 'linked' => 0, 'check' => [], 'unmatched' => []];
        $since = $this->liveSince();

        if ($since === null) {
            return ['message' => 'Quiqup has not been switched to Live yet, so there is nothing to compare.'] + $out;
        }
        if (! $this->settings->configured('live')) {
            return ['message' => 'Add the live API key under Store → Quiqup → Connection first.'] + $out;
        }
        $out['since'] = $since->toIso8601String();

        // 1. Quiqup's delivered orders since Live.
        $items = [];
        $from = $since->setTimezone('Asia/Dubai')->format('Y-m-d');
        $to = now('Asia/Dubai')->format('Y-m-d');
        for ($page = 1; $page <= max(1, min(self::MAX_PAGES, $maxPages)); $page++) {
            if (! $this->poller->spend()) {
                $out['message'] = 'The hourly limit of ' . QuiqupPoller::HOURLY_CEILING . ' Quiqup reads is used up; the rest is read next hour.';
                break;
            }
            $out['calls']++;
            $r = $this->client->listOrders('live', ['page' => $page, 'per_page' => 100, 'from' => $from, 'to' => $to, 'state' => 'delivery_complete']);
            if (! $r->ok()) {
                return ['message' => 'Quiqup did not answer: ' . $r->error] + $out;
            }
            $results = is_array($r->json['results'] ?? null) ? $r->json['results'] : [];
            foreach ($results as $item) {
                if (is_array($item) && ($item['state'] ?? null) === 'delivery_complete' && is_numeric($item['id'] ?? null)) {
                    $created = ShipmentSync::time($item['created_at'] ?? null);
                    if ($created === null || $created->gte($since)) {
                        $items[(int) $item['id']] = $item;
                    }
                }
            }
            if (count($results) < 100) {
                break;
            }
        }
        $out['read'] = count($items);

        if ($items === []) {
            return ['ok' => true] + $out;
        }

        // 2. Already linked to an order (booked from the website, or matched before): ShipmentSync has them.
        $linked = Shipment::query()->where('env', 'live')->whereIn('qq_id', array_keys($items))->pluck('qq_id')->map(fn ($v) => (int) $v)->all();
        $out['linked'] = count($linked);
        $items = array_diff_key($items, array_flip($linked));

        // 3. The website's orders since a fortnight before Live (a parcel can leave days after its order), in one read.
        $orders = Order::query()
            ->where('created_at', '>=', $since->subDays(14))
            ->whereIn('status', [...self::OPEN, 'completed'])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('shipments')->whereColumn('shipments.order_id', 'orders.id')->whereNotNull('shipments.active_key'))
            ->get(['id', 'order_number', 'status', 'phone', 'shipping_address', 'billing_address']);

        $byNumber = [];
        $byPhone = [];
        foreach ($orders as $o) {
            $n = self::digits((string) $o->order_number);
            if ($n !== '') {
                $byNumber[$n] = isset($byNumber[$n]) ? false : $o;   // false: two orders share the digits -- never guess
            }
            foreach (self::phones($o) as $p) {
                $byPhone[$p][$o->id] = $o;
            }
        }

        $claimed = [];
        foreach ($items as $id => $item) {
            $partner = is_scalar($item['partner_order_id'] ?? null) ? mb_substr((string) $item['partner_order_id'], 0, 40) : '';
            $phone = self::itemPhone($item);
            $row = ['qq_id' => $id, 'partner' => $partner, 'phone' => self::mask($phone)];
            $order = null;
            $by = '';

            $n = self::digits($partner);
            if ($n !== '' && ($byNumber[$n] ?? null) instanceof Order) {
                $order = $byNumber[$n];
                $by = 'order number';
            } elseif ($phone !== null && isset($byPhone[$phone])) {
                $shipped = array_values(array_filter($byPhone[$phone], fn (Order $o) => $o->status === 'shipped' && ! isset($claimed[$o->id])));
                if (count($shipped) === 1) {
                    $order = $shipped[0];
                    $by = 'phone';
                } elseif (count($shipped) > 1) {
                    $out['check'][] = $row + ['reason' => count($shipped) . ' shipped orders have this phone: #' . implode(', #', array_map(fn ($o) => $o->order_number, $shipped))];

                    continue;
                }
            }

            if ($order === null) {
                $out['unmatched'][] = $row;

                continue;
            }
            if ($order->status === 'completed') {
                $out['already']++;

                continue;
            }
            if (isset($claimed[$order->id])) {
                $out['check'][] = $row + ['reason' => 'Order #' . $order->order_number . ' also matches Quiqup #' . $claimed[$order->id]];

                continue;
            }
            $claimed[$order->id] = $id;
            $out['matched'][] = $row + ['order_id' => (int) $order->id, 'number' => (string) $order->order_number, 'status' => (string) $order->status, 'by' => $by, '_item' => $item];
        }

        if ($apply) {
            foreach ($out['matched'] as $m) {
                if ($this->complete($m)) {
                    $out['done'][] = $m;
                }
            }
        }

        $strip = fn (array $rows) => array_map(fn ($m) => array_diff_key($m, ['_item' => 1]), $rows);
        $out['matched'] = $strip($out['matched']);
        $out['done'] = $strip($out['done']);
        $out['ok'] = true;

        return $out;
    }

    /** Link the Quiqup order to the website order, then complete it. */
    private function complete(array $m): bool
    {
        $item = $m['_item'];
        $obs = ShipmentSync::observe($item);
        $at = $obs['state_at'] ?? CarbonImmutable::now();

        $made = DB::transaction(function () use ($m, $item, $obs, $at) {
            $order = Order::query()->whereKey($m['order_id'])->lockForUpdate()->first(['id', 'status']);
            if ($order === null || ! in_array($order->status, self::OPEN, true)
                || Shipment::query()->where('active_key', $order->id)->exists()
                || Shipment::query()->where('env', 'live')->where('qq_id', $m['qq_id'])->exists()) {
                return false;
            }

            $kind = is_string($item['kind'] ?? null) ? $item['kind'] : (is_string($item['service_kind'] ?? null) ? $item['service_kind'] : 'partner_next_day');
            Shipment::create([
                'order_id' => $order->id,
                'env' => 'live',
                'generation' => 0,
                'test' => false,
                'request_uuid' => (string) Str::uuid(),
                'active_key' => $order->id,
                'qq_id' => $m['qq_id'],
                'qq_uuid' => $obs['uuid'] ?? null,
                'tracking_url' => $obs['tracking_url'] ?? null,
                'service_kind' => mb_substr($kind, 0, 24),
                'payment_mode' => ($item['payment_mode'] ?? '') === 'paid_on_delivery' ? 'paid_on_delivery' : 'pre_paid',
                'parcels' => 1,
                'job' => 'created',
                'state' => 'delivery_complete',
                'state_at' => $at,
                'delivered_at' => $obs['facts']['delivered_at'] ?? null,
                'next_poll_at' => null,
                'created_by' => 'Quiqup match',
            ]);

            OrderNote::create([
                'order_id' => $order->id,
                'author' => 'Quiqup',
                'is_customer_note' => false,
                'content' => 'Quiqup: Delivered (' . $at->setTimezone('Asia/Dubai')->format('j M, H:i') . ') · Quiqup #' . $m['qq_id'] . ', booked in Quiqdash, matched by ' . $m['by'] . '.',
            ]);

            return true;
        });

        if (! $made) {
            return false;
        }

        app(OrderStatus::class)->moveTo((int) $m['order_id'], 'completed', 'Quiqup', 'Quiqup: Delivered · matched by ' . $m['by']);

        return true;
    }

    private static function digits(string $s): string
    {
        return ltrim((string) preg_replace('/\D+/', '', $s), '0');
    }

    /** @return list<string> the order's phones in +971 form */
    private static function phones(Order $o): array
    {
        $out = [];
        foreach ([$o->phone, (array) $o->shipping_address, (array) $o->billing_address] as $src) {
            $p = is_array($src) ? ($src['phone'] ?? null) : $src;
            $e = is_string($p) ? UaePhone::e164($p) : null;
            if ($e !== null) {
                $out[$e] = $e;
            }
        }

        return array_values($out);
    }

    private static function itemPhone(array $item): ?string
    {
        foreach ([$item['destination']['contact_phone'] ?? null, $item['destination']['phone'] ?? null, $item['contact_phone'] ?? null] as $p) {
            if (is_string($p) && ($e = UaePhone::e164($p)) !== null) {
                return $e;
            }
        }

        return null;
    }

    private static function mask(?string $phone): string
    {
        return $phone === null ? '' : '••• ' . substr($phone, -4);
    }
}
