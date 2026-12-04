<?php

declare(strict_types=1);

namespace App\Mail;

use App\Http\Controllers\Store\OrderAddressController;
use App\Models\Order;
use App\Support\OrderLinks;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * "Ask to confirm address" (4 Dec 2026): the order screen asking the customer to check the delivery address,
 * because wallets (Apple Pay, Google Pay, cards) often send an old or incomplete one. The owner: "I can not see
 * here Address update request button, also preview me the email too".
 *
 * The UAE number email's shape (OrderPhoneRequest): Look A (emails.kit.order) in the ORDER's language, so it carries
 * the order chip, the help box, the sign-off and the footer; the signed link is built here, inside that locale.
 * It shows the address on the order (so the customer can say "that's right" without clicking) and one button to
 * the signed page (OrderLinks::addressUrl). No items or totals: this email is about one thing.
 */
class OrderAddressRequest extends OrderMail
{
    public string $addressUrl;

    /** @var list<string> */
    public array $addressLines;

    public string $firstName;

    public function __construct(Order $order)
    {
        parent::__construct($order);

        $this->addressUrl = OrderLinks::addressUrl($order);
        $ship = is_array($order->shipping_address) && $order->shipping_address !== [] ? $order->shipping_address
            : (is_array($order->billing_address) ? $order->billing_address : []);
        $this->addressLines = OrderAddressController::lines($ship);

        $first = trim((string) (($order->billing_address ?? [])['first_name'] ?? ''));
        $this->firstName = $first === '' ? '' : mb_convert_case(mb_strtolower($first), MB_CASE_TITLE);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('email.address_request.subject', ['number' => $this->orderNumber()]));
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.order-address-request',
            text: 'emails.order-address-request-text',
            with: [
                'kitTitle' => (string) $this->envelope()->subject,
                'eyebrow' => __('email.address_request.eyebrow'),
                'heading' => __('email.address_request.heading'),
                'body' => __('email.address_request.body_' . ($this->firstName === '' ? 'anon' : 'named'), ['name' => $this->firstName]),
            ],
        );
    }
}
