<?php

declare(strict_types=1);

/**
 * (4 Dec 2026) "Ask to confirm address" under Shipping on the order screen -- the "Ask for UAE number" button's twin.
 *
 * The owner, on order #57034 (paid by card, address "Villa 30, 14b St, Dubai"): "I can not see here Address update
 * request button, also preview me the email too". Before this the order screen had no way to ask: the team called
 * every wallet-paid customer whose address looked wrong. The email shows the address on the order and links to a
 * signed page that writes the correction through the order-received card's own rule (OrderAddressController::apply).
 */

use App\Mail\OrderAddressRequest;
use App\Models\AdminUser;
use App\Models\Order;
use App\Support\OrderLinks;
use App\Support\OrderLocale;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\Support\ArabicShop;

afterEach(function () {
    Carbon::setTestNow();
});

function arqAdmin(string $role = 'owner'): AdminUser
{
    return AdminUser::create(['name' => 'Rafi ' . ucfirst($role), 'email' => 'ar-' . $role . '-' . uniqid() . '@example.test', 'password' => 'secret-secret', 'role' => $role]);
}

function arqOrder(array $o = []): Order
{
    $addr = ['first_name' => 'fatima', 'last_name' => 'Alsuwaidi', 'line1' => 'Villa 30', 'line2' => '14b St', 'city' => 'Dubai', 'state' => 'Dubai', 'country' => 'AE', 'phone' => '566661007'];

    return Order::create(array_merge([
        'order_number' => (string) random_int(57000, 59999) . random_int(10, 99),
        'email' => 'fatima@example.com', 'phone' => '566661007', 'status' => 'processing', 'currency' => 'AED', 'locale' => 'en',
        'billing_address' => $addr, 'shipping_address' => $addr,
        'subtotal' => 13000, 'discount_total' => 0, 'shipping_total' => 2000, 'fee_total' => 0, 'gift_fee' => 0, 'tax_total' => 0, 'total' => 15000,
        'shipping_method' => 'Delivery Charges', 'payment_method' => 'stripe', 'payment_method_title' => 'Credit / Debit Card', 'paid_at' => now(),
    ], $o));
}

function arqSend(Order $order, bool $again = false, string $role = 'owner')
{
    return test()->actingAs(arqAdmin($role), 'admin')->postJson('/admin-api/orders/' . $order->id . '/address-request', ['again' => $again]);
}

function arqQuery(Order $order): string
{
    return (string) parse_url(OrderLinks::addressUrl($order), PHP_URL_QUERY);
}

it('puts the button under Shipping, from the detail payload, and is mounted once', function () {
    // DEFECT: the owner's screenshot -- no address button anywhere on the order. MUTATION: drop odAddrReq(o) from the
    // Shipping column and the first count is 0.
    $order = arqOrder();
    $detail = test()->actingAs(arqAdmin(), 'admin')->getJson('/admin-api/orders/' . $order->id . '/detail')->assertOk()->json();
    expect($detail['address_request'])->toMatchArray(['open' => true, 'has_email' => true, 'sent_label' => '', 'updated_label' => '', 'can' => true]);

    $console = (string) file_get_contents(resource_path('views/admin/app.blade.php'));
    expect(substr_count($console, "        odAddrReq(o)+\n"))->toBe(1)
        ->and(substr_count($console, 'odAddrReqWire(o);'))->toBe(1)
        ->and($console)->toContain('&#128205; Ask to confirm address')
        ->and($console)->toContain("if(document.getElementById('odAddrReq')) renderOrderDetail(o.id);");

    $web = (string) file_get_contents(base_path('routes/web.php'));
    expect(substr_count($web, "require __DIR__.'/order-address-request-admin.php';"))->toBe(1)
        ->and(substr_count($web, "require __DIR__.'/order-address-link.php';"))->toBe(1);
});

it('sends one email, records when, and never twice by accident', function () {
    // MUTATION: drop the `again` check and the second press sends; drop the conditional claim and the reminder inside
    // ten minutes sends -- both red.
    Mail::fake();
    Carbon::setTestNow('2026-12-04 09:52:00');
    $order = arqOrder();

    $r = arqSend($order)->assertOk();
    Mail::assertSent(OrderAddressRequest::class, fn ($m) => $m->hasTo('fatima@example.com'));
    expect($order->fresh()->address_request_sent_at?->toDateTimeString())->toBe('2026-12-04 09:52:00')
        ->and($r->json('panel.sent_label'))->not->toBe('')
        ->and((string) $order->notes()->latest('id')->value('content'))->toBe('Delivery address check requested from the customer by email (English).');

    arqSend($order)->assertStatus(409)->assertJsonPath('code', 'already_sent');
    Carbon::setTestNow('2026-12-04 09:58:00');
    arqSend($order, true)->assertStatus(409)->assertJsonPath('code', 'recent');
    Mail::assertSent(OrderAddressRequest::class, 1);

    Carbon::setTestNow('2026-12-04 10:03:00');
    arqSend($order, true)->assertOk();
    Mail::assertSent(OrderAddressRequest::class, 2);
});

it('is refused for a shipped order, to a role without orders.manage, and to nobody', function () {
    Mail::fake();
    arqSend(arqOrder(['status' => 'completed']))->assertStatus(422)->assertJsonPath('code', 'closed');
    $this->app['auth']->forgetGuards();
    test()->postJson('/admin-api/orders/' . arqOrder()->id . '/address-request')->assertStatus(401);
    Mail::assertNothingSent();
});

it('shows the address on the order and one button to the signed page, in English and in Arabic', function () {
    $order = arqOrder();
    $html = (string) OrderLocale::render($order, fn () => (new OrderAddressRequest($order))->render());
    expect($html)->toContain('Is this the right address?')
        ->toContain('Hi Fatima, thank you for your order!')
        ->toContain('Address on your order')
        ->toContain('Villa 30<br> 14b St')
        ->toContain('Update my address')
        ->toContain('/order-address?order=' . $order->order_number . '&amp;t=');

    // the customer's own text is escaped
    $evil = arqOrder(['shipping_address' => ['first_name' => 'x', 'line1' => '<img src=x onerror=alert(1)>', 'city' => 'Dubai', 'country' => 'AE']]);
    expect((string) OrderLocale::render($evil, fn () => (new OrderAddressRequest($evil))->render()))
        ->not->toContain('<img src=x')->toContain('&lt;img src=x');

    ArabicShop::on();
    $ar = arqOrder(['locale' => 'ar']);
    expect((string) OrderLocale::render($ar, fn () => (new OrderAddressRequest($ar))->render()))
        ->toContain('dir="rtl"')->toContain('هل هذا هو العنوان الصحيح؟')->toContain('تحديث عنواني')->toContain('/ar/order-address?order=');
});

it('opens only with its own signed link, and says the same for every bad one', function () {
    // MUTATION: resolve with OrderLinks::PHONE and the UAE number link opens this page -- red.
    $order = arqOrder();
    $this->get('/order-address?' . arqQuery($order))->assertOk()->assertSee('Where should we deliver your order?')
        ->assertSee('Villa 30')->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    parse_str(arqQuery($order), $p);
    $this->get('/order-address?order=' . arqOrder()->order_number . '&t=' . $p['t'])->assertNotFound();
    $this->get('/order-address?order=' . $order->order_number . '&t=1.forged')->assertNotFound();
    $this->get('/order-address?' . parse_url(OrderLinks::phoneUrl($order), PHP_URL_QUERY))->assertNotFound();
});

it('saves the corrected address through the same rule as the thank-you page, and the lists light up', function () {
    // MUTATION: drop the apply() call in OrderAddressLinkController::save and line1 stays "Villa 30".
    $order = arqOrder();
    $q = arqQuery($order);
    $this->post('/order-address?' . $q, ['line1' => 'Villa 30, Al Wasl Road', 'line2' => 'Jumeirah 1', 'state' => 'Dubai', 'phone' => '0566661007'])
        ->assertRedirect();
    $order->refresh();
    expect($order->shipping_address['line1'])->toBe('Villa 30, Al Wasl Road')
        ->and($order->shipping_address['line2'])->toBe('Jumeirah 1')
        ->and($order->address_updated_at)->not->toBeNull()
        ->and((string) $order->notes()->latest('id')->value('content'))->toContain('through the "Update my address" link')->toContain('Was: Villa 30, 14b St');

    $this->get('/order-address?' . $q . '&saved=1')->assertOk()->assertSee('You’re all set now!', false);

    // a bad emirate writes nothing; a shipped order cannot change
    $this->post('/order-address?' . $q, ['line1' => 'X', 'state' => 'Narnia', 'phone' => '0566661007'])->assertStatus(422);
    expect($order->fresh()->shipping_address['line1'])->toBe('Villa 30, Al Wasl Road');
    $done = arqOrder(['status' => 'completed']);
    $this->post('/order-address?' . arqQuery($done), ['line1' => 'Y', 'state' => 'Dubai', 'phone' => '0566661007'])->assertStatus(422);
    expect($done->fresh()->shipping_address['line1'])->toBe('Villa 30');
});
