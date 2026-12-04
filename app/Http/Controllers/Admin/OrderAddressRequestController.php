<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Store\OrderPhoneController;
use App\Models\Order;
use App\Services\Mail\OrderMailer;
use App\Support\StoreTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Store -> Orders -> (an order) -> Shipping -> "Ask to confirm address" (4 Dec 2026).
 *
 *   POST /admin-api/orders/{id}/address-request   orders.manage (as "Ask for UAE number")
 *
 * The owner: "I can not see here Address update request button" -- the "Ask for UAE number" button's twin for the
 * delivery address. The email (App\Mail\OrderAddressRequest) shows the address on the order and links to the signed
 * "Update my address" page (Store\OrderAddressLinkController); a save there writes address_updated_at, which the
 * order lists highlight and this screen shows as "Updated by customer".
 *
 * NEVER TWICE BY ACCIDENT, the UAE number rules (OrderPhoneRequestController): the screen shows "sent · <date,
 * time>", a second send must say so (`again`) or is refused with the time of the first, and nothing goes within
 * MIN_GAP_MINUTES of the last -- the column is claimed with a conditional update before the email is sent, and a
 * send that fails puts the old value back. Only while the order can still change (pending / processing / on hold).
 */
final class OrderAddressRequestController extends Controller
{
    public const MIN_GAP_MINUTES = 10;

    public function send(Request $request, int $id): JsonResponse
    {
        $admin = $request->user('admin') ?? auth('admin')->user();

        if (! ($admin instanceof \App\Models\AdminUser && \App\Support\AdminRoles::can($admin, 'orders.manage'))) {
            return response()->json(['ok' => false, 'code' => 'forbidden', 'message' => 'Your role does not include asking customers for their address.'], 403);
        }

        $order = Order::query()->find($id);

        if ($order === null) {
            return response()->json(['ok' => false, 'code' => 'not_found', 'message' => 'No such order.'], 404);
        }

        if (! OrderPhoneController::open($order)) {
            return response()->json(['ok' => false, 'code' => 'closed', 'message' => 'This order can no longer change its address.', 'panel' => self::panel($order)], 422);
        }

        $before = $order->address_request_sent_at;

        if ($before !== null && ! $request->boolean('again')) {
            return response()->json(['ok' => false, 'code' => 'already_sent',
                'message' => 'Already sent on ' . self::label($before) . '.', 'panel' => self::panel($order)], 409);
        }

        $now = now();
        $claimed = Order::query()->whereKey($order->getKey())
            ->where(fn ($q) => $q->whereNull('address_request_sent_at')
                ->orWhere('address_request_sent_at', '<=', $now->copy()->subMinutes(self::MIN_GAP_MINUTES)))
            ->update(['address_request_sent_at' => $now]);

        if ($claimed === 0) {
            $order->refresh();

            return response()->json(['ok' => false, 'code' => 'recent',
                'message' => 'Already sent on ' . self::label($order->address_request_sent_at) . '. Wait ' . self::MIN_GAP_MINUTES . ' minutes before a reminder.',
                'panel' => self::panel($order)], 409);
        }

        $sent = app(OrderMailer::class)->addressRequest($order);

        if (! $sent['ok']) {
            Order::query()->whereKey($order->getKey())->update(['address_request_sent_at' => $before]);

            return response()->json(['ok' => false, 'code' => 'mail', 'message' => $sent['message'], 'panel' => self::panel($order->refresh())], 422);
        }

        $order->notes()->create([
            'author' => (string) ($admin->name ?? 'Admin'),
            'is_customer_note' => false,
            'content' => ($before === null ? 'Delivery address check requested' : 'Delivery address reminder sent')
                . ' from the customer by email (' . ((string) $order->locale === 'ar' ? 'Arabic' : 'English') . ').',
        ]);

        return response()->json(['ok' => true, 'message' => $sent['message'], 'panel' => self::panel($order->refresh())]);
    }

    /**
     * What the order screen draws under Shipping.
     *
     * @return array{open: bool, has_email: bool, sent_at: ?string, sent_label: string, updated_label: string}
     */
    public static function panel(Order $order): array
    {
        return [
            'open' => OrderPhoneController::open($order),
            'has_email' => str_contains((string) $order->email, '@'),
            'sent_at' => $order->address_request_sent_at?->toIso8601String(),
            'sent_label' => self::label($order->address_request_sent_at),
            'updated_label' => self::label($order->address_updated_at),
        ];
    }

    private static function label(mixed $at): string
    {
        return StoreTime::display($at)?->format('j M Y, g:i A') ?? '';
    }
}
