<?php

declare(strict_types=1);

namespace App\Http\Controllers\OwnerApp;

use App\Http\Controllers\Admin\QuiqupShipController;
use App\Http\Controllers\Controller;
use App\Services\Quiqup\QuiqupSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Response;

/**
 * Owner app -> an order -> "Schedule with Quiqup" (owner, 19 Dec: "i also want
 * such things in the owner app too, along with schedule with quipup options").
 *
 * Every call runs the ADMIN's own QuiqupShipController -- the same draft, the
 * same checks, the same queue and the same booking -- for ONE order, the one in
 * the path. The member's capability is checked HERE first, because the admin
 * capability map only guards /admin-api paths: quiqup.view for the card,
 * quiqup.ship to book. Off (Store -> Quiqup -> Off) every call answers 404, the
 * way the order page shows nothing.
 *
 * What goes back is an allowlist: never the admin payload as it is.
 */
class QuiqupController extends Controller
{
    use Concerns;

    /** The Delivery card for one order. */
    public function card(Request $request, int $id): JsonResponse
    {
        if ($r = $this->refuse($request, 'quiqup.view') ?? $this->off()) {
            return $r;
        }

        $sub = Request::create('/', 'GET', ['order' => $id]);
        $res = $this->delegate(fn () => app(QuiqupShipController::class)->shipment($sub));

        return $this->relay($res, fn ($d) => ['quiqup' => self::cardOut($d, $this->may($request, 'quiqup.ship'))]);
    }

    /** The sheet: the order's draft (phone, address, emirate, service) and anything that blocks it. */
    public function preview(Request $request, int $id): JsonResponse
    {
        if ($r = $this->refuse($request, 'quiqup.ship') ?? $this->off()) {
            return $r;
        }

        $res = $this->delegate(fn () => app(QuiqupShipController::class)->preview(self::sub(['ids' => [$id], 'defaults' => self::shippedOk($request)])));

        return $this->relay($res, function ($d) {
            $row = (array) (($d['rows'] ?? [])[0] ?? []);

            return [
                'mode' => (string) ($d['mode'] ?? ''),
                'services' => array_map('strval', (array) ($d['services'] ?? [])),
                'default_service' => (string) ($d['default_service'] ?? ''),
                'emirates' => array_values(array_map('strval', (array) ($d['emirates'] ?? []))),
                'row' => [
                    'number' => (string) ($row['number'] ?? ''),
                    'customer' => (string) ($row['customer'] ?? ''),
                    'phone' => (string) ($row['phone'] ?? ''),
                    'address1' => (string) ($row['address1'] ?? ''),
                    'town' => (string) ($row['town'] ?? ''),
                    'emirate' => (string) ($row['emirate'] ?? ''),
                    'export' => (bool) ($row['export'] ?? false),
                    'cod_aed' => isset($row['cod_aed']) ? (string) $row['cod_aed'] : null,
                    'service' => (string) ($row['service'] ?? ''),
                    'parcels' => max(1, (int) ($row['parcels'] ?? 1)),
                    'note' => (string) ($row['note'] ?? ''),
                    'blocks' => self::texts($row['blocks'] ?? []),
                    'warns' => self::texts($row['warns'] ?? []),
                    'booked' => ! empty($row['booked']),
                ],
            ];
        });
    }

    /** Queue the booking (one row, written at once), then send it: the same two steps the admin sheet takes. */
    public function schedule(Request $request, int $id): JsonResponse
    {
        if ($r = $this->refuse($request, 'quiqup.ship') ?? $this->off()) {
            return $r;
        }

        $row = array_filter([
            'phone' => $request->input('phone'),
            'address1' => $request->input('address1'),
            'emirate' => $request->input('emirate'),
            'service' => $request->input('service'),
            'parcels' => $request->input('parcels'),
            'note' => $request->input('note'),
        ], fn ($v) => $v !== null);

        // The admin controller validates every field (lengths, the emirate and
        // service lists, parcels 1-10); nothing else of the member's input reaches it.
        $res = $this->delegate(fn () => app(QuiqupShipController::class)->schedule(self::sub(['ids' => [$id], 'defaults' => self::shippedOk($request), 'rows' => [$id => $row]])));

        return $this->relay($res, function ($d) {
            $blocked = (array) (($d['blocked'] ?? [])[0] ?? []);
            $skipped = (array) (($d['skipped'] ?? [])[0] ?? []);

            return [
                'queued' => ! empty($d['queued']),
                'blocks' => self::texts($blocked['blocks'] ?? []),
                'skipped' => (string) ($skipped['reason'] ?? ''),
            ];
        });
    }

    /** Send the queued booking to Quiqup; the app calls again (a few times at most) while it is still queued. */
    public function step(Request $request, int $id): JsonResponse
    {
        if ($r = $this->refuse($request, 'quiqup.ship') ?? $this->off()) {
            return $r;
        }

        $res = $this->delegate(fn () => app(QuiqupShipController::class)->step(self::sub(['ids' => [$id]])));

        return $this->relay($res, fn ($d) => [
            'remaining' => (int) ($d['remaining'] ?? 0),
            'waiting' => (int) ($d['waiting'] ?? 0),
        ]);
    }

    /**
     * (29 Dec) Cancel the live booking at Quiqup: the admin's own cancel(), which
     * refuses once a courier is on the way and never touches the order itself.
     */
    public function cancel(Request $request, int $id): JsonResponse
    {
        if ($r = $this->refuse($request, 'quiqup.ship') ?? $this->off()) {
            return $r;
        }

        $res = $this->delegate(fn () => app(QuiqupShipController::class)->cancel(self::sub(['order_id' => $id, 'reason' => mb_substr(trim((string) $request->input('reason', '')), 0, 200)])));

        return $this->relay($res, fn ($d) => $this->after($request, $d));
    }

    /** (29 Dec) Cancel and book again (generation + 1): the admin's own rebook(). */
    public function rebook(Request $request, int $id): JsonResponse
    {
        if ($r = $this->refuse($request, 'quiqup.ship') ?? $this->off()) {
            return $r;
        }

        $res = $this->delegate(fn () => app(QuiqupShipController::class)->rebook(self::sub(['order_id' => $id])));

        return $this->relay($res, fn ($d) => $this->after($request, $d));
    }

    /** (29 Dec) Read the booking's state from Quiqup now: the admin's own refresh(), quiqup.view as there. */
    public function refresh(Request $request, int $id): JsonResponse
    {
        if ($r = $this->refuse($request, 'quiqup.view') ?? $this->off()) {
            return $r;
        }

        $res = $this->delegate(fn () => app()->call([app(QuiqupShipController::class), 'refresh'], ['request' => self::sub(['order_id' => $id])]));

        return $this->relay($res, fn ($d) => $this->after($request, $d));
    }

    /**
     * (29 Dec) The parcel label, as the admin's Label button prints it: the
     * admin's own labels() for this ONE order -- the same zero-byte refusal and
     * the same order note. The PDF is passed through as it is; a refusal is
     * the app's JSON shape.
     */
    public function label(Request $request, int $id): Response
    {
        if ($r = $this->refuse($request, 'quiqup.ship') ?? $this->off()) {
            return $r;
        }

        $sub = Request::create('/', 'GET', ['ids' => (string) $id]);
        $sub->setUserResolver(fn () => auth('admin')->user());
        $res = $this->delegate(fn () => app()->call([app(QuiqupShipController::class), 'labels'], ['request' => $sub]));

        if ($res->getStatusCode() === 200 && str_starts_with((string) $res->headers->get('Content-Type'), 'application/pdf')) {
            $res->headers->set('Content-Disposition', 'attachment; filename="quiqup-label-'.$id.'.pdf"');

            return $res;
        }

        return $this->relay($res, fn () => []);
    }

    /* -------------------------------------------------------------- helpers */

    /** After cancel / rebook / refresh: the admin's message and this order's card, allowlisted. */
    private function after(Request $request, array $d): array
    {
        $card = is_array($d['shipment'] ?? null) ? $d['shipment'] : [];

        return [
            'message' => (string) ($d['message'] ?? 'Done'),
            'quiqup' => self::cardOut($card, $this->may($request, 'quiqup.ship')),
        ];
    }

    /** "Include an order already marked shipped" -- the admin sheet's own tick, nothing else of defaults. */
    private static function shippedOk(Request $request): array
    {
        return $request->boolean('allow_shipped') ? ['allow_shipped' => true] : [];
    }

    /** @return array<string,mixed> the card, allowlisted */
    private static function cardOut(array $d, bool $canShip): array
    {
        $s = is_array($d['shipment'] ?? null) ? $d['shipment'] : null;

        return [
            'mode' => (string) ($d['mode'] ?? ''),
            'can_ship' => $canShip,
            'shipment' => $s === null ? null : [
                'job' => (string) ($s['job'] ?? ''),
                'state' => (string) ($s['state'] ?? ''),
                'state_label' => (string) ($s['state_label'] ?? ''),
                'done' => ($s['state'] ?? null) === 'delivery_complete',
                'test' => (bool) ($s['test'] ?? false),
                'qq_id' => (string) ($s['qq_id'] ?? ''),
                'tracking_url' => self::https($s['tracking_url'] ?? null),
                'service' => (string) ($s['service'] ?? ''),
                'payment' => (string) ($s['payment'] ?? ''),
                'error' => (string) ($s['error'] ?? ''),
                'parcels' => max(1, (int) ($s['parcels'] ?? 1)),
                // A booking Quiqup still holds. A CANCELLED one keeps its qq_id, and reading that as
                // live hid "Schedule with Quiqup" on every order whose booking had been cancelled.
                'live' => in_array($s['job'] ?? '', ['queued', 'creating', 'created'], true),
                'cancellable' => (bool) ($s['cancellable'] ?? false),
                'dashboard' => self::https($s['dashboard'] ?? null),
            ],
        ];
    }

    /** A tracking link becomes an href only when it is https. */
    private static function https(mixed $url): string
    {
        return is_string($url) && str_starts_with($url, 'https://') ? $url : '';
    }

    /** @return list<string> */
    private static function texts(mixed $list): array
    {
        return array_values(array_map(fn ($b) => (string) (is_array($b) ? ($b['text'] ?? '') : $b), is_array($list) ? $list : []));
    }

    /** 404 while Quiqup is Off (or not installed): the app shows nothing for it. */
    private function off(): ?JsonResponse
    {
        return self::on() ? null : response()->json(['ok' => false, 'code' => 'off', 'message' => 'Quiqup is off.'], 404);
    }

    /** Quiqup is installed and not Off: the same rule as Store -> Orders (OrdersApiController::qqOn). */
    public static function on(): bool
    {
        return Schema::hasTable('shipments') && app(QuiqupSettings::class)->mode() !== 'off';
    }

    private static function sub(array $input): Request
    {
        $sub = Request::create('/', 'POST');
        $sub->headers->set('Accept', 'application/json');
        $sub->setJson(new InputBag($input));
        $sub->request = new InputBag($input);
        $sub->setUserResolver(fn () => auth('admin')->user());

        return $sub;
    }

    private function delegate(\Closure $call): Response
    {
        try {
            $res = $call();
        } catch (ValidationException $e) {
            return response()->json(['ok' => false, 'message' => collect($e->errors())->flatten()->first() ?? 'Check the form.'], 422);
        }

        return $res instanceof Response ? $res : response()->json(['ok' => false], 500);
    }

    private function relay(Response $res, \Closure $shape): JsonResponse
    {
        $d = $res instanceof JsonResponse ? (array) $res->getData(true) : [];

        if ($res->getStatusCode() !== 200 || (isset($d['ok']) && $d['ok'] === false)) {
            return response()->json([
                'ok' => false,
                'code' => (string) ($d['code'] ?? 'refused'),
                'message' => (string) ($d['message'] ?? 'That did not go through.'),
            ], $res->getStatusCode() === 200 ? 422 : $res->getStatusCode());
        }

        return response()->json(['ok' => true] + $shape($d));
    }
}
