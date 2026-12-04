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
 * APPLE PAY / GOOGLE PAY FIRST, DETAILS LATER (the owner, 4 Dec 2026): "if for apple pay, for sure the system should
 * not stop in any case, just collect the payment and on thank you customer can update the details" -- then "apply it
 * only for apple pay / google pay, for the rest, the phone and email will be required. as before."
 *
 * The defect, on the shop: pressing Apple Pay with the boxes empty never opened the sheet -- the form was checked
 * first and the shopper was sent to fill in Email, First name, Phone, Address (cart tracking, 4 Dec, 3:15 PM). Now the
 * wallet sheet supplies the email and phone and the order needs nothing else from the form; the typed card, Tabby,
 * Tamara and cash on delivery are exactly as before.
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

/** Only the email and the country, as the Apple Pay sheet leaves the form (express-wallets' fromSheet()). */
function cpfBare(array $over = []): array
{
    return array_merge(['billing_email' => 'anin@example.com', 'billing_country' => 'AE', 'payment_method' => 'stripe',
        'express_wallet' => 'apple_pay'], $over);
}

function cpfJson(array $fields)
{
    return test()->withCredentials()->withoutMiddleware(Illuminate\Cookie\Middleware\EncryptCookies::class)
        ->withUnencryptedCookie(CartService::COOKIE, cpfCart()->token)->postJson('/checkout/place', $fields);
}

it('places an Apple Pay order, and a Google Pay one, with nothing but the email', function () {
    // MUTATION: make $byWallet false in CheckoutController::place() and this answers 422 (phone, name, address, city).
    cpfProvider('stripe', ['secret_key' => 'sk_live_cpf000', 'publishable_key' => 'pk_live_cpf000']);
    Http::fake(['*/v1/payment_intents*' => Http::response(['id' => 'pi_cpf', 'client_secret' => 'pi_cpf_secret', 'status' => 'requires_payment_method'], 200)]);

    cpfJson(cpfBare())->assertOk()->assertJsonPath('client_secret', 'pi_cpf_secret');

    $order = Order::latest('id')->firstOrFail();
    expect($order->payment_method)->toBe('stripe')
        ->and($order->email)->toBe('anin@example.com')
        ->and($order->phone)->toBeNull()
        ->and((string) ($order->shipping_address['line1'] ?? ''))->toBe('');

    cpfJson(cpfBare(['express_wallet' => 'google_pay', 'billing_email' => 'g@example.com']))->assertOk();
    expect(Order::latest('id')->firstOrFail()->email)->toBe('g@example.com');
});

it('takes the phone and name the wallet sheet handed over when the boxes were empty', function () {
    cpfProvider('stripe', ['secret_key' => 'sk_live_cpf001', 'publishable_key' => 'pk_live_cpf001']);
    Http::fake(['*/v1/payment_intents*' => Http::response(['id' => 'pi_cpf1', 'client_secret' => 'pi_cpf1_secret', 'status' => 'requires_payment_method'], 200)]);

    cpfJson(cpfBare(['billing_phone' => '+971501234567', 'billing_first_name' => 'Anin John']))->assertOk();

    $order = Order::latest('id')->firstOrFail();
    expect($order->phone)->toBe('+971501234567')->and($order->billing_address['first_name'])->toBe('Anin');
});

it('never refuses an authorised Apple Pay order over an over-long box or an account with no password', function () {
    // The defect: the sheet is authorised BEFORE place() runs, so an address pasted past 255 characters, or "create an
    // account" ticked with the password left empty, came back 422 after the shopper had approved the payment.
    // MUTATION: delete the trimming block under $byWallet in CheckoutController::place() and this is 422.
    cpfProvider('stripe', ['secret_key' => 'sk_live_cpf003', 'publishable_key' => 'pk_live_cpf003']);
    Http::fake(['*/v1/payment_intents*' => Http::response(['id' => 'pi_cpf3', 'client_secret' => 'pi_cpf3_secret', 'status' => 'requires_payment_method'], 200)]);

    $long = ['billing_address_1' => str_repeat('Villa 12 ', 40), 'billing_first_name' => str_repeat('Anin ', 40),
        'billing_phone' => str_repeat('5', 60), 'customer_note' => str_repeat('n', 700), 'create_account' => '1', 'account_password' => ''];
    cpfJson(cpfBare($long))->assertOk();

    $order = Order::latest('id')->firstOrFail();
    expect(mb_strlen((string) $order->shipping_address['line1']))->toBe(255)
        ->and(mb_strlen((string) $order->phone))->toBe(40)
        ->and(\App\Models\User::where('email', 'anin@example.com')->exists())->toBeFalse();

    // The typed card is not touched: the same boxes are still refused there.
    cpfJson(array_merge(cpfBare($long), ['express_wallet' => '', 'billing_city' => 'Dubai', 'billing_state' => 'Dubai']))
        ->assertStatus(422)->assertJsonValidationErrors(['billing_address_1', 'billing_phone', 'account_password']);
});

it('keeps every field for the typed card, as before', function () {
    // MUTATION: drop the express_wallet condition from $byWallet and the typed card is placed with an email only.
    cpfProvider('stripe', ['secret_key' => 'sk_live_cpf003', 'publishable_key' => 'pk_live_cpf003']);
    $typed = cpfBare();
    unset($typed['express_wallet']);
    foreach ([$typed, cpfBare(['express_wallet' => '']), cpfBare(['express_wallet' => 'paypal'])] as $fields) {
        $r = cpfJson($fields)->assertStatus(422);
        expect(json_encode($r->json()))->toContain('billing_phone')->toContain('billing_first_name')->toContain('billing_address_1');
    }
    expect(Order::count())->toBe(0);
});

it('still needs the email for an Apple Pay order', function () {
    cpfProvider('stripe', ['secret_key' => 'sk_live_cpf002', 'publishable_key' => 'pk_live_cpf002']);
    cpfJson(cpfBare(['billing_email' => '']))->assertStatus(422);
    expect(Order::count())->toBe(0);
});

it('still needs every field for cash on delivery, whatever express_wallet says', function () {
    $r = cpfJson(cpfBare(['payment_method' => 'cod']))->assertStatus(422);
    expect(Order::count())->toBe(0);
    expect(json_encode($r->json()))->toContain('billing_phone')->toContain('billing_first_name')->toContain('billing_address_1');
});

it('still needs every field for Tabby and Tamara, whatever express_wallet says', function () {
    foreach (['tabby', 'tamara'] as $m) {
        $r = cpfJson(cpfBare(['payment_method' => $m]))->assertStatus(422);
        expect(json_encode($r->json()))->toContain('billing_phone')->toContain('billing_first_name');
    }
    expect(Order::count())->toBe(0);
});

it('never stops Apple Pay / Google Pay on the form: the sheet asks for the email and phone instead', function () {
    // MUTATION: put `if (!formReady()) return;` back into ece.on('click') and this is red.
    $src = file_get_contents(resource_path('views/partials/checkout/express-wallets.blade.php'));
    preg_match("/ece\\.on\\('click', function \\(event\\) \\{(.*?)\\n    \\}\\);/s", $src, $m);
    expect(preg_replace('#/\*.*?\*/#s', '', $m[1] ?? ''))->not->toContain('formReady')->not->toContain('reportValidity')
        ->toContain('event.resolve();')
        ->and($src)->toContain('fromSheet(payload(), event.billingDetails || {}, event.expressPaymentType)')
        ->and($src)->toContain("out.express_wallet = wallet === 'google_pay' ? 'google_pay' : 'apple_pay';")
        ->and($src)->not->toContain('function formReady')
        ->and($src)->toContain("var eceOptions = {\n      /* The sheet collects the shopper's email and phone: the form is not asked for them (see the click handler). */\n      emailRequired: true,\n      phoneNumberRequired: true,");
    // the card form's own check is untouched: the typed card is stopped exactly as before
    expect(file_get_contents(resource_path('views/partials/checkout/state-optional.blade.php')))->not->toContain("billing_phone");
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

it('checks a typed email exactly as the server does before it trusts it over the wallet\'s', function () {
    // The defect this prevents: a typed email the browser accepted and StorefrontEmail refused would fail the order AFTER
    // the shopper had authorised Apple Pay. MUTATION: loosen emailOk()'s domain pattern and the "a@b.c" row is red.
    $node = trim((string) shell_exec('command -v node'));
    if ($node === '') {
        $this->markTestSkipped('node is not installed');
    }
    $src = file_get_contents(resource_path('views/partials/checkout/express-wallets.blade.php'));
    $js = substr($src, strpos($src, '  function emailOk(v)'), strpos($src, '  /* ------------------------------------------------------------ the amount */') - strpos($src, '  function emailOk(v)'));
    $cases = ['anin.jjohn@gmail.com', 'abc123xyz@privaterelay.appleid.com', 'a@b.c', 'anin@', '', 'x..y@mail.com', '.x@mail.com',
        'a@mail.co', 'ü@mail.com', 'a b@mail.com', 'a@@b.com', 'a@-b.com', 'a@b-.com', 'a@sub.domain.ae', '"a"@mail.com', 'a@mail.c0m', str_repeat('a', 65).'@mail.com'];
    $file = tempnam(sys_get_temp_dir(), 'cwf').'.js';
    file_put_contents($file, $js."\nprocess.stdout.write(JSON.stringify(".json_encode($cases).".map(emailOk)));\n"
        ."process.stdout.write('|'+JSON.stringify(fromSheet({billing_email:' anin@',billing_phone:'',billing_first_name:''},{email:'a@icloud.com',phone:'+971501234567',name:'Anin John'},'google_pay')));"
        ."process.stdout.write('|'+JSON.stringify(fromSheet({billing_email:' typed@gmail.com ',billing_phone:'050',billing_first_name:'T'},{email:'a@icloud.com',phone:'+9715',name:'A'},'apple_pay')));"
        ."process.stdout.write('|'+JSON.stringify(fromSheet({billing_email:'a'.repeat(60)+'@'+'b'.repeat(100)+'.com'},{email:'a@icloud.com'},'apple_pay').billing_email));");
    [$verdicts, $filled, $kept, $tooLong] = explode('|', (string) shell_exec(escapeshellarg($node).' '.escapeshellarg($file)));
    @unlink($file);

    expect(json_decode($verdicts, true))->toBe(array_map(fn ($c) => \App\Rules\StorefrontEmail::passes($c), $cases))
        ->and(json_decode($filled, true))->toBe(['billing_email' => 'a@icloud.com', 'billing_phone' => '+971501234567', 'billing_first_name' => 'Anin John', 'express_wallet' => 'google_pay'])
        ->and(json_decode($kept, true))->toBe(['billing_email' => 'typed@gmail.com', 'billing_phone' => '050', 'billing_first_name' => 'T', 'express_wallet' => 'apple_pay'])
        // a typed email StorefrontEmail accepts but longer than place()'s max:160 gives way to the sheet's
        ->and(json_decode($tooLong, true))->toBe('a@icloud.com');
});
