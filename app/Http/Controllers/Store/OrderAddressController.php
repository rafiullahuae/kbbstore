<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Support\AddressRegions;
use App\Support\OrderEmirate;
use App\Support\UaePhone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * THE ORDER-RECEIVED PAGE'S ADDRESS CHECK (the owner, 3 Dec 2026):
 *
 *   "if the order is paid, then on thank you page, somewhere the shipping address need to show, bcz mostly people do
 *    apple pay etc, and the addresses are absolutely wrong, so we always need to call to ask for correct [address] ...
 *    upon click 'Edit' or 'Update Address' the fields should display and edit the address instantly on the same page
 *    with message 'You're all set now'."
 *
 * WHO. Only the browser that may see the order-received page for this order (CheckoutController::mayViewOrder: the
 * browser that placed it, or its signed-in customer) -- anything else gets the same 404 as an order that does not
 * exist, so this cannot probe order numbers. Only a paid-method order (not cash on delivery) that has not left the
 * shop (pending / processing / on hold).
 *
 * WHAT. Building, area, emirate (one of the country's list when it has one), phone: written into the order's
 * shipping address, the emirate column refreshed, and an order note so the team sees the old and the new address.
 */
final class OrderAddressController extends Controller
{
    public const EDITABLE = ['pending', 'processing', 'onhold'];

    public static function offered(?Order $order): bool
    {
        return $order !== null && (string) $order->payment_method !== 'cod' && in_array((string) $order->status, self::EDITABLE, true);
    }

    public function update(Request $request): JsonResponse
    {
        $number = trim((string) $request->input('order', ''));
        $order = $number === '' || strlen($number) > 64 ? null : Order::where('order_number', $number)->first();

        if ($order === null || ! app(CheckoutController::class)->mayViewOrder($request, $order) || ! self::offered($order)) {
            return response()->json(['ok' => false], 404);
        }

        $new = self::apply($order, $request->all(), 'on the order-received page');

        if ($new === null) {
            return response()->json(['ok' => false, 'message' => __('store.order_received.check_failed')], 422);
        }

        return response()->json(['ok' => true, 'lines' => self::lines($new), 'message' => __('store.order_received.check_done')]);
    }

    /**
     * Validate and write a corrected delivery address -- the one rule for the order-received page's card and the
     * "Update my address" page the address request email opens (OrderAddressLinkController). Returns the new
     * shipping address, or null (nothing written) when a field is missing or wrong. $where finishes the order
     * note's sentence ("on the order-received page").
     *
     * @param  array<string, mixed>  $input  line1, line2, state, phone
     * @return array<string, mixed>|null
     */
    public static function apply(Order $order, array $input, string $where): ?array
    {
        $ship = is_array($order->shipping_address) ? $order->shipping_address : [];
        $country = strtoupper((string) ($ship['country'] ?? 'AE')) ?: 'AE';
        $listed = AddressRegions::has($country);

        $v = Validator::make($input, [
            'line1' => ['required', 'string', 'max:255'],
            'line2' => ['nullable', 'string', 'max:255'],
            'state' => [$listed ? 'required' : 'nullable', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:40'],
        ]);
        $digits = preg_replace('/\D+/', '', (string) ($input['phone'] ?? '')) ?? '';
        $state = trim((string) ($input['state'] ?? ''));
        $canonical = $listed ? AddressRegions::canonical($country, $state) : ($state !== '' ? $state : null);

        if ($v->fails() || strlen($digits) < 7 || strlen($digits) > 15 || ($listed && $canonical === null)) {
            return null;
        }

        $old = self::oneLine($ship);
        $new = array_merge($ship, [
            'line1' => trim((string) ($input['line1'] ?? '')),
            'line2' => trim((string) ($input['line2'] ?? '')),
            'state' => (string) ($canonical ?? ''),
            // the emirate is the city on this shop (the checkout's list mode); a country with no list keeps its city
            'city' => $listed ? (string) $canonical : (string) ($ship['city'] ?? ''),
            'phone' => trim((string) ($input['phone'] ?? '')),
        ]);

        DB::transaction(function () use ($order, $new, $old, $where) {
            $order->shipping_address = $new;
            if (OrderEmirate::ready()) {
                $order->ship_emirate = OrderEmirate::read($new, $order->billing_address);
            }
            // (3 Dec) the lists highlight an order the customer corrected: the address always, the phone when it
            // differs from the order's own (the contact the team calls), which then follows it like the
            // "Update my number" page does.
            $order->address_updated_at = now();
            $typed = (string) $new['phone'];
            $same = fn ($p) => UaePhone::e164((string) $p) ?? (preg_replace('/\D+/', '', (string) $p) ?? '');
            if ($same($typed) !== $same($order->phone)) {
                $phone = UaePhone::e164($typed) ?? $typed;
                $billing = is_array($order->billing_address) ? $order->billing_address : [];
                $order->phone = $phone;
                $order->billing_address = ['phone' => $phone] + $billing;
                $order->phone_updated_at = now();
            }
            $order->save();
            $order->notes()->create([
                'author' => 'system',
                'is_customer_note' => false,
                'content' => 'The customer updated the delivery address '.$where.'. Was: '.$old.' -- Now: '.self::oneLine($new),
            ]);
        });

        return $new;
    }

    /** @return list<string> the address as the page prints it (plain text; the page sets textContent) */
    public static function lines(array $a): array
    {
        return array_values(array_filter([
            trim(($a['first_name'] ?? '').' '.($a['last_name'] ?? '')),
            (string) ($a['line1'] ?? ''),
            (string) ($a['line2'] ?? ''),
            implode(', ', array_unique(array_filter(array_map(fn ($x) => AddressRegions::localName((string) ($a['country'] ?? ''), (string) $x),
                [(string) ($a['city'] ?? ''), (string) ($a['state'] ?? '')])))),
            (string) ($a['phone'] ?? ''),
        ], fn ($l) => trim($l) !== ''));
    }

    private static function oneLine(array $a): string
    {
        return implode(', ', array_filter([(string) ($a['line1'] ?? ''), (string) ($a['line2'] ?? ''), (string) ($a['city'] ?? ''), (string) ($a['state'] ?? ''), (string) ($a['phone'] ?? '')], fn ($l) => trim($l) !== '')) ?: '(none)';
    }
}
