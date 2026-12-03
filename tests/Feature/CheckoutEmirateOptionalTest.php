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
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * THE EMIRATE IS ASKED FOR CASH ON DELIVERY ONLY (the owner, 3 Dec 2026, cart #4409): a shopper paying by card /
 * Apple Pay / Google Pay / Tabby / Tamara pressed Place order without picking the emirate, the checkout forced her to,
 * and she left without ordering. Now: a paid order without an emirate is placed (the city is the area, else the
 * building line, so Tabby and Tamara are still sent a city); cash on delivery still refuses it; and the page's select
 * loses `required` whenever a paid method is picked.
 */
beforeEach(function () {
    app(\App\Services\CheckoutLayout::class)->restore();
    app(SettingsService::class)->set(\App\Services\Payments\GatewayCountries::SETTING, json_encode(['cod' => []]));
    PaymentProvider::query()->delete();
    app(GatewayCredentials::class)->forget();
    PaymentProvider::create(['id' => 'cod', 'title' => 'Cash on delivery', 'enabled' => true, 'mode' => 'test', 'position' => 0]);
    app(SettingsService::class)->set('cod_fee', 0);
    Http::preventStrayRequests();
    (new ShippingSeeder())->run();
    ShippingService::flushZones();
});

function cheoProvider(string $id, array $config): void
{
    $row = PaymentProvider::create(['id' => $id, 'title' => ucfirst($id), 'enabled' => true, 'mode' => 'live', 'position' => 1]);
    $row->config = $config;
    $row->save();
    app(GatewayCredentials::class)->forget();
}

function cheoCart(): Cart
{
    $cart = Cart::create(['token' => (string) Str::uuid(), 'currency' => 'AED', 'status' => 'active',
        'shipping_country' => 'AE', 'last_activity_at' => now()]);
    $p = Product::create(['slug' => 'cheo-'.Str::random(8), 'name' => 'Rice Toner', 'status' => 'publish',
        'is_visible' => true, 'price' => 250, 'stock_status' => 'instock']);
    $cart->items()->create(['product_id' => $p->id, 'quantity' => 1, 'unit_price' => 25000]);

    return $cart;
}

function cheoFields(array $over = []): array
{
    return array_merge([
        'billing_email' => 'mariam@example.com', 'billing_phone' => '+971500000000',
        'billing_first_name' => 'Mariam Saeed', 'billing_address_1' => 'Marina Heights, Apt 1203',
        'billing_address_2' => 'Dubai Marina', 'billing_country' => 'AE', 'payment_method' => 'cod',
    ], $over);
}

function cheoPost(array $over = [])
{
    return test()->withoutMiddleware(Illuminate\Cookie\Middleware\EncryptCookies::class)
        ->withUnencryptedCookie(CartService::COOKIE, cheoCart()->token)
        ->post('/checkout/place', cheoFields($over));
}

it('starts Tamara with no emirate picked, sending the area as the city', function () {
    // MUTATION: put 'required' back on billing_state in CheckoutController::place() and this is refused. RED.
    cheoProvider('tamara', ['api_token' => 'cheo-tamara-token', 'notification_token' => 'cheo-n', 'webhook_secret' => 'cheo-whsec-0123456789']);
    Http::fake(['*/checkout' => Http::response(['order_id' => 'tam_cheo', 'checkout_url' => 'https://checkout.tamara.co/cheo'])]);

    cheoPost(['payment_method' => 'tamara'])->assertSessionHasNoErrors()->assertRedirect('https://checkout.tamara.co/cheo');

    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/checkout')
        && (($r->data()['shipping_address']['city'] ?? null) === 'Dubai Marina'));
    $order = Order::latest('id')->firstOrFail();
    expect($order->transaction_id)->toBe('tam_cheo')->and($order->shipping_address['line1'])->toBe('Marina Heights, Apt 1203');
});

it('starts Tabby with no emirate and no area, sending the building as the city', function () {
    cheoProvider('tabby', ['public_key' => 'pk_cheo', 'secret_key' => 'sk_cheo', 'merchant_code' => 'kbb']);
    Http::fake(['*/api/v2/checkout' => Http::response(['id' => 's_cheo', 'status' => 'created', 'payment' => ['id' => 'p_cheo'],
        'configuration' => ['available_products' => ['installments' => [['web_url' => 'https://checkout.tabby.ai/cheo']]]]])]);

    cheoPost(['payment_method' => 'tabby', 'billing_address_2' => ''])->assertSessionHasNoErrors()->assertRedirect('https://checkout.tabby.ai/cheo');

    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/api/v2/checkout')
        && (($r->data()['payment']['shipping_address']['city'] ?? '') !== ''));
});

it('opens a card payment with no emirate picked', function () {
    cheoProvider('stripe', ['secret_key' => 'sk_live_cheo000', 'publishable_key' => 'pk_live_cheo000']);
    Http::fake(['*/v1/payment_intents*' => Http::response(['id' => 'pi_cheo', 'client_secret' => 'pi_cheo_secret', 'status' => 'requires_payment_method'], 200)]);

    test()->withCredentials()->withoutMiddleware(Illuminate\Cookie\Middleware\EncryptCookies::class)
        ->withUnencryptedCookie(CartService::COOKIE, cheoCart()->token)
        ->postJson('/checkout/place', cheoFields(['payment_method' => 'stripe']))
        ->assertOk()->assertJsonPath('client_secret', 'pi_cheo_secret');
    expect(Order::latest('id')->firstOrFail()->payment_method)->toBe('stripe');
});

it('still refuses cash on delivery without the emirate, and reads an emirate the area names', function () {
    cheoPost()->assertSessionHasErrors('billing_state');
    expect(Order::count())->toBe(0);

    // a paid order whose area IS an emirate keeps it as the emirate
    cheoProvider('stripe', ['secret_key' => 'sk_live_cheo001', 'publishable_key' => 'pk_live_cheo001']);
    Http::fake(['*/v1/payment_intents*' => Http::response(['id' => 'pi_c2', 'client_secret' => 'pi_c2_secret', 'status' => 'requires_payment_method'], 200)]);
    test()->withCredentials()->withoutMiddleware(Illuminate\Cookie\Middleware\EncryptCookies::class)
        ->withUnencryptedCookie(CartService::COOKIE, cheoCart()->token)
        ->postJson('/checkout/place', cheoFields(['payment_method' => 'stripe', 'billing_address_2' => 'Sharjah']))->assertOk();
    expect(Order::latest('id')->firstOrFail()->shipping_address['city'])->toBe('Sharjah');
});

it('drops required from the emirate on the page whenever a paid method is picked', function () {
    // MUTATION: drop the @include of partials.checkout.state-optional and this is red.
    $html = test()->withoutMiddleware(Illuminate\Cookie\Middleware\EncryptCookies::class)
        ->withUnencryptedCookie(CartService::COOKIE, cheoCart()->token)->get('/checkout')->assertOk()->getContent();
    expect(substr_count($html, "s.required=!m||m.value==='cod'"))->toBe(1);
});
