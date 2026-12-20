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

    /** Previous orders: a longer history, still inside QuiqupPoller's hourly 30. */
    public const MAX_PAGES_PREVIOUS = 20;

    /** Statuses a delivered parcel may complete (ShipmentSync::forward to 'completed'). */
    private const OPEN = ['processing', 'onhold', 'shipped'];

    public function __construct(
        private QuiqupClient $client,
        private QuiqupSettings $settings,
        private QuiqupPoller $poller,
    ) {}

    /** How long one read of Quiqup's recent orders answers every order marked Shipped (a bulk change reads once). */
    public const RECENT_TTL = 120;

    /**
     * (20 Dec 2026) An order marked Shipped by hand: look it up in Quiqup BEFORE its shipped email is written, and
     * link it when found. The owner: "if it's shipped manually, then the system should find the order id in quiqup
     * before sending shipped email against that order. and if order id not found in quiqup, then it should not
     * include any quiqup stuff in the email". Same rules as every other link: order number, or the phone of the one
     * Shipped order. Null when not found, not Live, or the hourly read ceiling is spent -- and the email then goes
     * exactly as before. At most one Quiqup read per RECENT_TTL seconds, however many orders are marked at once.
     */
    public function findFor(Order $order): ?Shipment
    {
        $id = (int) $order->getKey();
        if ($id <= 0 || Shipment::query()->where('order_id', $id)->whereNotNull('active_key')->exists()) {
            return null;   // booked from the website, or already linked: nothing to find
        }
        $since = $this->liveSince();
        if ($since === null || $this->settings->mode() !== 'live' || ! $this->settings->configured('live')) {
            return null;
        }

        $items = $this->recent($since);
        if ($items === []) {
            return null;
        }
        $linked = Shipment::query()->where('env', 'live')->whereIn('qq_id', array_keys($items))->pluck('qq_id')->map(fn ($v) => (int) $v)->all();
        $items = array_diff_key($items, array_flip($linked));

        $out = ['matched' => [], 'check' => [], 'unmatched' => [], 'already' => 0];
        $this->match($items, $since, false, $since, $out);
        foreach ($out['matched'] as $m) {
            if ((int) $m['order_id'] === $id) {
                return $this->link($m);
            }
        }

        return null;
    }

    /** @return array<int, array<string,mixed>>  Quiqup's orders of the last fortnight since Live, not cancelled. Cached briefly. */
    private function recent(CarbonImmutable $since): array
    {
        $key = 'quiqup:recent:' . $since->getTimestamp();
        $hit = \Illuminate\Support\Facades\Cache::get($key);
        if (is_array($hit)) {
            return $hit;
        }
        $from = $since->max(now()->subDays(14)->toImmutable())->setTimezone('Asia/Dubai')->format('Y-m-d');
        $to = now()->setTimezone('Asia/Dubai')->format('Y-m-d');
        $items = [];
        for ($page = 1; $page <= 2; $page++) {
            if (! $this->poller->spend()) {
                return $items;   // not cached: the next order tries again once the hour turns
            }
            $r = $this->client->listOrders('live', ['page' => $page, 'per_page' => 100, 'from' => $from, 'to' => $to]);
            if (! $r->ok()) {
                return $items;
            }
            $results = is_array($r->json['results'] ?? null) ? $r->json['results'] : [];
            foreach ($results as $item) {
                $st = is_array($item) ? ($item['state'] ?? null) : null;
                if (is_array($item) && is_numeric($item['id'] ?? null) && QuiqupStates::wellFormed($st) && $st !== 'cancelled') {
                    $items[(int) $item['id']] = $item;
                }
            }
            if (count($results) < 100) {
                break;
            }
        }
        \Illuminate\Support\Facades\Cache::put($key, $items, self::RECENT_TTL);

        return $items;
    }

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
    /**
     * @param  CarbonImmutable|null  $before  null: Quiqup orders since Live, completed the normal way.
     *     A date: the PREVIOUS orders, Quiqup orders from that date up to Live (owner, 19 Dec: "complete previous
     *     orders. but silently, no emails ... give me the proper list so i can confirm"). Those complete with every
     *     customer message held back, and a phone match may be any open order, because he confirms each row.
     * @param  list<int>|null  $onlyIds  apply only to these website orders: the rows the owner ticked on the list.
     */
    public function run(bool $apply, int $maxPages = self::MAX_PAGES, ?CarbonImmutable $before = null, ?array $onlyIds = null): array
    {
        $out = ['ok' => false, 'message' => '', 'since' => null, 'read' => 0, 'calls' => 0, 'matched' => [], 'done' => [], 'already' => 0, 'linked' => 0, 'check' => [], 'unmatched' => []];
        $since = $this->liveSince();

        if ($since === null) {
            return ['message' => 'Quiqup has not been switched to Live yet, so there is nothing to compare.'] + $out;
        }
        if (! $this->settings->configured('live')) {
            return ['message' => 'Add the live API key under Store → Quiqup → Connection first.'] + $out;
        }
        $live = $since;
        $previous = $before !== null;
        if ($previous) {
            if ($before->gte($live)) {
                return ['message' => 'Choose a date before Quiqup went Live (' . $live->setTimezone('Asia/Dubai')->format('j M Y') . ').'] + $out;
            }
            $since = $before;
        }
        $out['since'] = $since->toIso8601String();
        $out['until'] = $previous ? $live->toIso8601String() : null;

        // 1. Quiqup's delivered orders in the window: since Live, or from the chosen date up to Live.
        $items = [];
        $from = $since->setTimezone('Asia/Dubai')->format('Y-m-d');
        $to = ($previous ? $live : now())->setTimezone('Asia/Dubai')->format('Y-m-d');
        for ($page = 1; $page <= max(1, min($previous ? self::MAX_PAGES_PREVIOUS : self::MAX_PAGES, $maxPages)); $page++) {
            if (! $this->poller->spend()) {
                $out['message'] = 'The hourly limit of ' . QuiqupPoller::HOURLY_CEILING . ' Quiqup reads is used up; the rest is read next hour.';
                break;
            }
            $out['calls']++;
            // Since Live: EVERY state Quiqup lists (owner, 19 Dec: "57170 i made the shipped myself ... quiqup must see
            // that in the website already shipped, so the quiqup will update the statuses further"), so an order booked
            // in Quiqdash is linked while on the road, not only once delivered. Previous orders: delivered ones only.
            $r = $this->client->listOrders('live', ['page' => $page, 'per_page' => 100, 'from' => $from, 'to' => $to] + ($previous ? ['state' => 'delivery_complete'] : []));
            if (! $r->ok()) {
                return ['message' => 'Quiqup did not answer: ' . $r->error] + $out;
            }
            $results = is_array($r->json['results'] ?? null) ? $r->json['results'] : [];
            foreach ($results as $item) {
                $st = is_array($item) ? ($item['state'] ?? null) : null;
                if (is_array($item) && is_numeric($item['id'] ?? null) && QuiqupStates::wellFormed($st) && $st !== 'cancelled'
                    && ($st === 'delivery_complete' || ! $previous)) {
                    $created = ShipmentSync::time($item['created_at'] ?? null);
                    if ($created === null ? ! $previous : ($created->gte($since) && (! $previous || $created->lt($live)))) {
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

        $this->match($items, $since, $previous, $live, $out);

        if ($apply) {
            foreach ($out['matched'] as $m) {
                if ($onlyIds !== null && ! in_array($m['order_id'], $onlyIds, true)) {
                    continue;
                }
                if ($previous ? $this->complete($m, true) : $this->linkAndApply($m)) {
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

    /**
     * A webhook for a Quiqup order the shop never booked (made in Quiqdash): link it to its website order now, so
     * this update and every later one moves the order. Null when it matches nothing (the sweep tries again later).
     */
    public function linkFromWebhook(string $env, array $payload): ?Shipment
    {
        $since = $this->liveSince();
        if ($env !== 'live' || $since === null || ! is_numeric($payload['id'] ?? null) || ($payload['state'] ?? null) === 'cancelled') {
            return null;
        }
        $out = ['matched' => [], 'check' => [], 'unmatched' => [], 'already' => 0];
        $this->match([(int) $payload['id'] => $payload], $since, false, $since, $out);
        $m = $out['matched'][0] ?? null;

        return $m === null ? null : $this->link($m);
    }

    /**
     * Match Quiqup orders to website orders, filling $out's matched / check / unmatched / already.
     *
     * @param  array<int, array<string,mixed>>  $items
     */
    private function match(array $items, CarbonImmutable $since, bool $previous, CarbonImmutable $live, array &$out): void
    {
        // The website's orders since a fortnight before the window (a parcel can leave days after its order), in one read.
        $orders = Order::query()
            ->where('created_at', '>=', $since->subDays(14))
            ->when($previous, fn ($q) => $q->where('created_at', '<', $live))
            ->whereIn('status', [...self::OPEN, 'completed'])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('shipments')->whereColumn('shipments.order_id', 'orders.id')->whereNotNull('shipments.active_key'))
            ->get(['id', 'order_number', 'status', 'phone', 'shipping_address', 'billing_address', 'created_at', 'total']);

        if ($orders->isEmpty()) {
            foreach ($items as $id => $item) {
                $out['unmatched'][] = ['qq_id' => $id, 'partner' => is_scalar($item['partner_order_id'] ?? null) ? mb_substr((string) $item['partner_order_id'], 0, 40) : '', 'phone' => self::mask(self::itemPhone($item))];
            }

            return;
        }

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
                // Automatic: only an order he marked Shipped. Previous orders: any open one, since he confirms each row.
                $shipped = array_values(array_filter($byPhone[$phone], fn (Order $o) => ($previous ? $o->status !== 'completed' : $o->status === 'shipped') && ! isset($claimed[$o->id])));
                if (count($shipped) === 1) {
                    $order = $shipped[0];
                    $by = 'phone';
                } elseif (count($shipped) > 1) {
                    $out['check'][] = $row + ['reason' => count($shipped) . ($previous ? ' open' : ' shipped') . ' orders have this phone: #' . implode(', #', array_map(fn ($o) => $o->order_number, $shipped))];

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
            $billing = is_array($order->billing_address) ? $order->billing_address : [];
            $out['matched'][] = $row + ['order_id' => (int) $order->id, 'number' => (string) $order->order_number, 'status' => (string) $order->status, 'by' => $by,
                'name' => mb_substr(trim(($billing['first_name'] ?? '') . ' ' . ($billing['last_name'] ?? '')), 0, 60),
                'placed' => $order->created_at?->toIso8601String(), 'total' => \App\Support\Money::plain((int) $order->total),
                'qq_state' => QuiqupStates::adminLabel((string) ($item['state'] ?? '')),
                'delivered' => ($item['state'] ?? null) === 'delivery_complete' ? ShipmentSync::time($item['state_updated_at'] ?? null)?->toIso8601String() : null, '_item' => $item];
        }
    }

    /** Since Live: link, then let ShipmentSync apply Quiqup's state the way it does for every booking. */
    private function linkAndApply(array $m): bool
    {
        $s = $this->link($m);
        if ($s === null) {
            return false;
        }
        $obs = ShipmentSync::observe($m['_item']);
        if ($obs !== null) {
            app(ShipmentSync::class)->observeAndApply($s, $obs, 'poll');
        }

        return true;
    }

    /**
     * The shipment row for a Quiqdash order: no state yet (the event that follows sets it, writes the note and moves
     * the order forward), polled from now on like any booking, so later states arrive by webhook or poll.
     */
    private function link(array $m): ?Shipment
    {
        $item = $m['_item'];
        $obs = ShipmentSync::observe($item) ?? [];

        return DB::transaction(function () use ($m, $item, $obs) {
            $order = Order::query()->whereKey($m['order_id'])->lockForUpdate()->first(['id', 'status']);
            if ($order === null || ! in_array($order->status, self::OPEN, true)
                || Shipment::query()->where('active_key', $order->id)->exists()
                || Shipment::query()->where('env', 'live')->where('qq_id', $m['qq_id'])->exists()) {
                return null;
            }
            $kind = is_string($item['kind'] ?? null) ? $item['kind'] : (is_string($item['service_kind'] ?? null) ? $item['service_kind'] : 'partner_next_day');
            $s = Shipment::create([
                'order_id' => $order->id, 'env' => 'live', 'generation' => 0, 'test' => false,
                'request_uuid' => (string) Str::uuid(), 'active_key' => $order->id,
                'qq_id' => $m['qq_id'], 'qq_uuid' => $obs['uuid'] ?? null, 'tracking_url' => $obs['tracking_url'] ?? null,
                'service_kind' => mb_substr($kind, 0, 24),
                'payment_mode' => ($item['payment_mode'] ?? '') === 'paid_on_delivery' ? 'paid_on_delivery' : 'pre_paid',
                'parcels' => 1, 'job' => 'created', 'next_poll_at' => now()->addMinutes(30)->format('Y-m-d H:i:s.u'),
                'created_by' => 'Quiqup match',
            ]);
            OrderNote::create([
                'order_id' => $order->id, 'author' => 'Quiqup', 'is_customer_note' => false,
                'content' => 'Linked to Quiqup #' . $m['qq_id'] . ' (booked in Quiqdash), matched by ' . $m['by'] . '. Quiqup\'s updates now move this order.',
            ]);

            return $s;
        });
    }

    /** Previous orders: link the delivered Quiqup order and complete the website order silently. */
    private function complete(array $m, bool $silent = false): bool
    {
        $item = $m['_item'];
        $obs = ShipmentSync::observe($item);
        $at = $obs['state_at'] ?? CarbonImmutable::now();

        $made = DB::transaction(function () use ($m, $item, $obs, $at, $silent) {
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
                'content' => 'Quiqup: Delivered (' . $at->setTimezone('Asia/Dubai')->format('j M, H:i') . ') · Quiqup #' . $m['qq_id'] . ', booked in Quiqdash, matched by ' . $m['by'] . '.'
                    . ($silent ? ' Completed silently for the record: no email, app notification or review request to the customer.' : ''),
            ]);

            return true;
        });

        if (! $made) {
            return false;
        }

        $move = fn () => app(OrderStatus::class)->moveTo((int) $m['order_id'], 'completed', 'Quiqup', 'Quiqup: Delivered · matched by ' . $m['by']);

        if (! $silent) {
            $move();

            return true;
        }

        // Silent: the order email and the shop-app push share this gate (OrderMailer); the review request is
        // scheduled by its own listener after commit, so the row it just wrote is removed before anything sends it.
        app(\App\Services\Mail\OrderStatusMailPolicy::class)->whileSuppressed('Quiqup: previous orders completed for the record', $move);
        try {
            DB::table(\App\Services\Reviews\ReviewRequests::TABLE)->where('order_id', $m['order_id'])->where('status', 'scheduled')->delete();
        } catch (\Throwable) {
            // No review_requests table on this server: nothing was scheduled.
        }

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
