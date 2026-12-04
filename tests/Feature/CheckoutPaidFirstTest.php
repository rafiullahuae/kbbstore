<?php

declare(strict_types=1);

use App\Models\Cart;
use App\Models\Order;
use App\Models\PaymentProvider;
use App\Models\Product;
use App\Services\CartService;
use App\Services\Payments\GatewayCredentials;
use App\Services\SettingsService;
use App\Services\ShippingService;
use Database\Seeders\ShippingSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * PAID FIRST, DETAILS LATER (the owner, 4 Dec 2026): "nothing should stop if the payment method is selected except
 * COD. the rest of the details can be added later, specially when customer press apple pay ... just collect the
 * payment and on thank you customer can update the details."
 *
 * The defect, on the shop: a shopper pressed Place order with the boxes empty and was stopped with "fields to fix:
 * Email, First name, Phone, Address" (cart tracking, 4 Dec, 3:15 PM), and pressing Apple Pay did the same -- the sheet
 * never opened until every box was filled. Now a card / Apple Pay / Google Pay order needs the email only (the wallet
 * sheet supplies it), cash on delivery still needs everything, and Tabby and Tamara still need what their own APIs
 * refuse a session without.
 */
beforeEach(function () {
    app(\App\Services\CheckoutLayout::class)->restore();
    PaymentProvider::query()->delete();
    app(GatewayCredentials::class)->forget();
    PaymentProvider::create(['id' => 'cod', 'title' => 'Cash on delivery', 'enabled' => true, 'mode' => 'test', 'position' => 0]);
    app(SettingsService::class)->set('cod_fee', 0);
    Http::preventStrayRequests();
    (new ShippingSeeder())->run();
    ShippingService::flushZones();
});

function cpfProvider(string $id, array $config): void
{
    $row = PaymentProvider::create(['id' => $id, 'title' => ucfirst($id), 'enabled' => true, 'mode' => 'live', 'position' => 1]);
    $row->config = $config;
    $row->save();
    app(GatewayCredentials::class)->forget();
}

function cpfCart(): Cart
{
    $cart = Cart::create(['token' => (string) Str::uuid(), 'currency' => 'AED', 'status' => 'active',
        'shipping_country' => 'AE', 'last_activity_at' => now()]);
    $p = Product::create(['slug' => 'cpf-'.Str::random(8), 'name' => 'Pink Collagen Balm', 'status' => 'publish',
        'is_visible' => true, 'price' => 120, 'stock_status' => 'instock']);
    $cart->items()->create(['product_id' => $p->id, 'quantity' => 1, 'unit_price' => 12000]);

    return $cart;
}

/** Only the email and the country, as Apple Pay's sheet leaves it. */
function cpfBare(array $over = []): array
{
    return array_merge(['billing_email' => 'anin@example.com', 'billing_country' => 'AE', 'payment_method' => 'stripe'], $over);
}

function cpfJson(array $fields)
{
    return test()->withCredentials()->withoutMiddleware(Illuminate\Cookie\Middleware\EncryptCookies::class)
        ->withUnencryptedCookie(CartService::COOKIE, cpfCart()->token)->postJson('/checkout/place', $fields);
}

it('places a card / Apple Pay order with nothing but the email', function () {
    // MUTATION: make $byCard false in CheckoutController::place() and this answers 422 (phone, name, address, city).
    cpfProvider('stripe', ['secret_key' => 'sk_live_cpf000', 'publishable_key' => 'pk_live_cpf000']);
    Http::fake(['*/v1/payment_intents*' => Http::response(['id' => 'pi_cpf', 'client_secret' => 'pi_cpf_secret', 'status' => 'requires_payment_method'], 200)]);

    cpfJson(cpfBare())->assertOk()->assertJsonPath('client_secret', 'pi_cpf_secret');

    $order = Order::latest('id')->firstOrFail();
    expect($order->payment_method)->toBe('stripe')
        ->and($order->email)->toBe('anin@example.com')
        ->and($order->phone)->toBeNull()
        ->and((string) ($order->shipping_address['line1'] ?? ''))->toBe('');
});

it('takes the phone and name the wallet sheet handed over when the boxes were empty', function () {
    cpfProvider('stripe', ['secret_key' => 'sk_live_cpf001', 'publishable_key' => 'pk_live_cpf001']);
    Http::fake(['*/v1/payment_intents*' => Http::response(['id' => 'pi_cpf1', 'client_secret' => 'pi_cpf1_secret', 'status' => 'requires_payment_method'], 200)]);

    cpfJson(cpfBare(['billing_phone' => '+971501234567', 'billing_first_name' => 'Anin John']))->assertOk();

    $order = Order::latest('id')->firstOrFail();
    expect($order->phone)->toBe('+971501234567')->and($order->billing_address['first_name'])->toBe('Anin');
});

it('still needs the email for a card order', function () {
    cpfProvider('stripe', ['secret_key' => 'sk_live_cpf002', 'publishable_key' => 'pk_live_cpf002']);
    cpfJson(cpfBare(['billing_email' => '']))->assertStatus(422);
    expect(Order::count())->toBe(0);
});

it('still needs every field for cash on delivery', function () {
    $r = cpfJson(cpfBare(['payment_method' => 'cod']))->assertStatus(422);
    expect(Order::count())->toBe(0);
    expect(json_encode($r->json()))->toContain('billing_phone')->toContain('billing_first_name')->toContain('billing_address_1');
});

it('still needs Tabby and Tamara\'s own required fields (name, phone, address)', function () {
    foreach (['tabby', 'tamara'] as $m) {
        $r = cpfJson(cpfBare(['payment_method' => $m]))->assertStatus(422);
        expect(json_encode($r->json()))->toContain('billing_phone')->toContain('billing_first_name');
    }
    expect(Order::count())->toBe(0);
});

it('takes required off the contact and address boxes on the page only while the card is chosen', function () {
    // MUTATION: drop the `f[i].required=` loop from partials/checkout/state-optional and this is red.
    $html = test()->withoutMiddleware(Illuminate\Cookie\Middleware\EncryptCookies::class)
        ->withUnencryptedCookie(CartService::COOKIE, cpfCart()->token)->get('/checkout')->assertOk()->getContent();
    expect(substr_count($html, "f[i].required=!m||m.value!=='stripe'"))->toBe(1)
        ->and($html)->toContain("'billing_phone','billing_first_name','billing_last_name','billing_address_1','billing_city'");
});

it('never stops Apple Pay / Google Pay on the form: the sheet asks for the email and phone instead', function () {
    // WalletPaidFirst. MUTATION: put `if (!formReady()) return;` back into ece.on('click') and this is red.
    $src = file_get_contents(resource_path('views/partials/checkout/express-wallets.blade.php'));
    preg_match("/ece\\.on\\('click', function \\(event\\) \\{(.*?)\\n    \\}\\);/s", $src, $m);
    expect(preg_replace('#/\*.*?\*/#s', '', $m[1] ?? ''))->not->toContain('formReady')->not->toContain('reportValidity')
        ->toContain('event.resolve({ emailRequired: true, phoneNumberRequired: true })')
        ->and($src)->toContain('fromSheet(payload(), event.billingDetails || {})');
});

it('opens the address boxes at once on the thank-you page when the order was paid with no address', function () {
    // MUTATION: drop $kbbAcEmpty from partials/checkout/address-check and the form stays hidden behind an empty box
    // and a "Yes, it's correct" button.
    $addr = ['first_name' => 'Anin', 'last_name' => '', 'line1' => '', 'city' => '', 'state' => '', 'country' => 'AE', 'phone' => null];
    $o = Order::create(['order_number' => 'CPF0001', 'email' => 'anin@example.com', 'status' => 'processing', 'currency' => 'AED',
        'subtotal' => 12000, 'discount_total' => 0, 'shipping_total' => 0, 'fee_total' => 0, 'tax_total' => 0, 'gift_fee' => 0,
        'total' => 12000, 'shipping_method' => 'Standard delivery', 'payment_method' => 'stripe', 'payment_method_title' => 'Apple Pay',
        'paid_at' => now(), 'billing_address' => $addr, 'shipping_address' => $addr]);
    $html = test()->withSession(['kbb_last_order' => $o->order_number])->get('/checkout/success?order='.$o->order_number)->assertOk()->getContent();

    expect($html)->toContain('data-ac-lines hidden>')->toContain('data-ac-acts hidden>')
        ->toContain('<form class="co-addr-f" data-ac-form novalidate>')->toContain('data-ac-cancel hidden>');
});

it('keeps the thank-you address card exactly as it was when the order has an address', function () {
    $addr = ['first_name' => 'Anin', 'last_name' => 'John', 'line1' => 'Marina Tower 2', 'city' => 'Dubai', 'state' => 'Dubai', 'country' => 'AE', 'phone' => '+971500000000'];
    $o = Order::create(['order_number' => 'CPF0002', 'email' => 'anin@example.com', 'status' => 'processing', 'currency' => 'AED',
        'subtotal' => 12000, 'discount_total' => 0, 'shipping_total' => 0, 'fee_total' => 0, 'tax_total' => 0, 'gift_fee' => 0,
        'total' => 12000, 'shipping_method' => 'Standard delivery', 'payment_method' => 'stripe', 'payment_method_title' => 'Apple Pay',
        'paid_at' => now(), 'billing_address' => $addr, 'shipping_address' => $addr]);
    $html = test()->withSession(['kbb_last_order' => $o->order_number])->get('/checkout/success?order='.$o->order_number)->assertOk()->getContent();

    expect($html)->toContain('<div class="co-addr-box" data-ac-lines>')->toContain('<div class="co-addr-acts" data-ac-acts>')
        ->toContain('<form class="co-addr-f" data-ac-form hidden novalidate>');
});
