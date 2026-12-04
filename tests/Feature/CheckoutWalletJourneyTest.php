<?php

declare(strict_types=1);

use App\Mail\NewOrderAlert;
use App\Mail\OrderAddressRequest;
use App\Mail\OrderConfirmation;
use App\Models\AdminUser;
use App\Models\Cart;
use App\Models\Order;
use App\Models\PaymentProvider;
use App\Models\Product;
use App\Services\CartService;
use App\Services\Invoices\InvoiceDocument;
use App\Services\Payments\GatewayCredentials;
use App\Services\Payments\GatewayRegistry;
use App\Services\Quiqup\OrderDraft;
use App\Services\SettingsService;
use App\Services\ShippingService;
use Database\Seeders\ShippingSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\OrdersAdminRoutes;
use Tests\Support\OwnerAppRoutes as OA;

/**
 * THE WHOLE LIFE OF AN APPLE PAY ORDER THAT ARRIVED WITH NOTHING BUT AN EMAIL (4 Dec 2026, the owner: "that's very
 * sensitive change. make sure everything must works fine without any bug or errors etc. don't assume on anything").
 *
 * Every screen and document that reads an order's phone or address is opened for such an order, in English and in
 * Arabic: placing it, Stripe's "succeeded" webhook (receipt + merchant alert), the order-received page and its address
 * card, the admin list and order screen, the owner app list and order, the invoice, the courier (Quiqup) draft, the
 * "Ask to confirm address" email, and the shopper adding the address afterwards. A 500, a thrown view or an English
 * leak on the Arabic page fails here.
 */
const CWJ_SIGNING = 'whsec_cwj_signing_secret_value';
const CWJ_URL = 'whsec-url-cwj-0123456789abcdef';

beforeEach(function () {
    app(\App\Services\CheckoutLayout::class)->restore();
    PaymentProvider::query()->delete();
    $row = PaymentProvider::create(['id' => 'stripe', 'title' => 'Credit / debit card', 'enabled' => true, 'mode' => 'test', 'position' => 0]);
    $row->config = ['publishable_key' => 'pk_test_cwj', 'secret_key' => 'sk_test_cwj', 'webhook_signing_secret' => CWJ_SIGNING, 'webhook_secret' => CWJ_URL];
    $row->save();
    app(GatewayCredentials::class)->forget();
    Http::preventStrayRequests();
    Http::fake(['*/v1/payment_intents*' => Http::response(['id' => 'pi_cwj', 'client_secret' => 'pi_cwj_secret', 'status' => 'requires_payment_method'], 200)]);
    (new ShippingSeeder())->run();
    ShippingService::flushZones();
    OA::wire($this->app);
    OA::member(OA::admin());
    OrdersAdminRoutes::wire(app());
    app(\App\Services\Mail\MailSettings::class)->save(['mail_merchant_address' => 'shop@example.test']);
    app(SettingsService::class)->set(\App\Support\Locale::SETTING_ENABLED, true);
});

function cwjPlace(string $prefix, string $email): Order
{
    $cart = Cart::create(['token' => (string) Str::uuid(), 'currency' => 'AED', 'status' => 'active', 'shipping_country' => 'AE', 'last_activity_at' => now()]);
    $p = Product::create(['slug' => 'cwj-'.Str::random(8), 'name' => 'PDRN Pink Collagen Balm', 'status' => 'publish', 'is_visible' => true, 'price' => 129, 'stock_status' => 'instock']);
    $cart->items()->create(['product_id' => $p->id, 'quantity' => 1, 'unit_price' => 12900]);

    test()->withCredentials()->withoutMiddleware(Illuminate\Cookie\Middleware\EncryptCookies::class)
        ->withUnencryptedCookie(CartService::COOKIE, $cart->token)
        ->postJson($prefix.'/checkout/place', ['billing_email' => $email, 'billing_country' => 'AE', 'payment_method' => 'stripe', 'express_wallet' => 'apple_pay'])
        ->assertOk()->assertJsonPath('client_secret', 'pi_cwj_secret');

    return Order::where('email', $email)->latest('id')->firstOrFail();
}

function cwjSucceeded(Order $order): void
{
    $raw = json_encode(['id' => 'evt_'.uniqid(), 'type' => 'payment_intent.succeeded', 'data' => ['object' => [
        'id' => 'pi_cwj', 'status' => 'succeeded', 'amount' => (int) $order->total, 'amount_received' => (int) $order->total,
        'currency' => 'aed', 'metadata' => ['order_number' => $order->order_number]]]]);
    $ts = time();
    $request = Request::create('/api/payments/webhook/stripe/'.CWJ_URL, 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => "t={$ts},v1=".hash_hmac('sha256', $ts.'.'.$raw, CWJ_SIGNING)], $raw);
    $route = new \Illuminate\Routing\Route(['POST'], '/api/payments/webhook/{gateway}/{secret}', fn () => null);
    $route->bind($request);
    $request->setRouteResolver(fn () => $route);

    expect(app(GatewayRegistry::class)->find('stripe')->handleWebhook($request)->accepted)->toBeTrue();
}

it('carries an email-only Apple Pay order through every screen and email, in English and Arabic, without an error', function () {
    Mail::fake();

    foreach (['' => 'en', '/ar' => 'ar'] as $prefix => $lang) {
        $order = cwjPlace($prefix, "wallet-{$lang}@example.com");
        expect($order->locale)->toBe($lang)->and($order->phone)->toBeNull();

        // Stripe says succeeded: paid, receipt and merchant alert built and rendered
        cwjSucceeded($order);
        $order->refresh();
        expect($order->paid_at)->not->toBeNull()->and($order->status)->toBe('processing');
        Mail::assertSent(OrderConfirmation::class, fn ($m) => $m->hasTo($order->email) && strlen((string) $m->render()) > 1000);
        Mail::assertSent(NewOrderAlert::class, fn ($m) => strlen((string) $m->render()) > 500);

        // the order-received page, in the order's language, with the address boxes open
        $html = test()->withSession(['kbb_last_order' => $order->order_number])
            ->get($prefix.'/checkout/success?order='.$order->order_number)->assertOk()->getContent();
        expect($html)->toContain('<form class="co-addr-f" data-ac-form novalidate>')
            ->toContain(e(__('store.order_received.check_heading', [], $lang)))
            ->toContain(e(__('store.order_received.check_save', [], $lang)));
        if ($lang === 'ar') {
            foreach (['check_heading', 'check_lead', 'check_line1', 'check_line2', 'check_state', 'check_phone', 'check_save'] as $k) {
                expect(__('store.order_received.'.$k, [], 'ar'))->not->toBe(__('store.order_received.'.$k, [], 'en'));
                expect($html)->not->toContain(e(__('store.order_received.'.$k, [], 'en')));
            }
        }

        // the admin list and order screen
        test()->actingAs(AdminUser::firstOrCreate(['email' => 'cwj-admin@example.test'], ['name' => 'Cwj', 'password' => 'secret-secret', 'role' => 'owner']), 'admin');
        expect(collect(test()->getJson('/admin-api/orders-list')->assertOk()->json('orders'))->pluck('id'))->toContain($order->id);
        test()->getJson('/admin-api/orders/'.$order->id.'/detail')->assertOk();

        // the owner app list and order
        [$c] = OA::enrol($this);
        OA::get($this, 'orders', $c)->assertOk();
        OA::get($this, 'orders/'.$order->id, $c)->assertOk();

        // the invoice and the courier draft (which must name what is missing, not throw)
        expect(app(InvoiceDocument::class)->present($order->fresh('items')))->toBeArray();
        expect(app(OrderDraft::class)->drafts([$order->id], []))->toBeArray()->toHaveCount(1);

        // "Ask to confirm address" with no address on file
        expect(strlen((string) (new OrderAddressRequest($order->fresh()))->render()))->toBeGreaterThan(500);

        // the shopper adds the address and phone on the order-received page
        test()->withSession(['kbb_last_order' => $order->order_number])->postJson('/checkout/success/address', [
            'order' => $order->order_number, 'line1' => 'Villa 7, Street 12', 'line2' => 'Al Barsha 2', 'state' => 'Dubai', 'phone' => '+971 55 123 4567',
        ])->assertOk()->assertJsonPath('ok', true);
        $order->refresh();
        expect($order->shipping_address['line1'])->toBe('Villa 7, Street 12')
            ->and($order->shipping_address['state'])->toBe('Dubai')
            ->and((string) $order->phone)->not->toBe('');
    }
});
