<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Support\OrderLinks;
use App\Support\Url;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * "Update my address" (4 Dec 2026): the page the address request email opens.
 *
 * WHAT THE SIGNED LINK MAY DO: correct the delivery address of one order while it is still being prepared or
 * delivered (OrderPhoneController::OPEN). It shows that order's delivery address -- the email already carried it to
 * the same inbox -- and nothing else: no items, no email address, no other order.
 *
 * WHAT IT WRITES: exactly what the order-received page's card writes (OrderAddressController::apply(), one rule):
 * the shipping address, the emirate column, address_updated_at (the lists' highlight), the phone when it changed,
 * and a note with the old and the new address.
 */
final class OrderAddressLinkController extends Controller
{
    public function show(Request $request): Response
    {
        $order = $this->resolve($request);

        return $this->page($order, $request, $order === null ? 404 : 200);
    }

    public function save(Request $request): Response|RedirectResponse
    {
        $order = $this->resolve($request);

        if ($order === null) {
            return $this->page(null, $request, 404);
        }

        if (! OrderPhoneController::open($order)) {
            return $this->page($order, $request, 422);
        }

        $input = $request->only(['line1', 'line2', 'state', 'phone']);

        if (OrderAddressController::apply($order, $input, 'through the "Update my address" link') === null) {
            return $this->page($order, $request, 422, __('store.order_received.check_failed'), $input);
        }

        return redirect()->to(Url::to('/order-address') . '?' . http_build_query([
            'order' => (string) $order->order_number,
            't' => (string) $request->input('t', ''),
            'saved' => 1,
        ]));
    }

    private function resolve(Request $request): ?Order
    {
        return OrderLinks::resolve(
            OrderLinks::ADDRESS,
            (string) $request->input('order', ''),
            (string) $request->input('t', ''),
        );
    }

    /** @param  array<string, mixed>  $typed */
    private function page(?Order $order, Request $request, int $status = 200, string $error = '', array $typed = []): Response
    {
        $ship = $order !== null && is_array($order->shipping_address) ? $order->shipping_address : [];

        return response()->view('store.order-address', [
            'order' => $order,
            'token' => (string) $request->input('t', ''),
            'ship' => array_merge($ship, array_map(static fn ($v) => (string) $v, $typed)),
            'lines' => OrderAddressController::lines($ship),
            'saved' => $order !== null && $request->boolean('saved') && $order->address_updated_at !== null,
            'open' => $order !== null && OrderPhoneController::open($order),
            'error' => $error,
        ], $status)->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
