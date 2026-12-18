<?php

declare(strict_types=1);

use App\Models\Cart;
use App\Models\Order;
use App\Models\PaymentProvider;
use App\Models\Product;
use App\Models\ShippingMethod;
use App\Models\ShippingZone;
use App\Services\CartService;
use App\Services\Quiqup\OrderDraft;
use App\Services\Quiqup\QuiqupSettings;
use App\Services\SettingsService;
use App\Services\ShippingService;
use App\Support\AddressRegions;
use Database\Seeders\ShippingSeeder;
use Illuminate\Support\Facades\Http;
use Tests\Support\QuiqupKit;

/**
 * AL AIN IN THE EMIRATE LISTS -- the owner, 18 December 2026, over the Quiqup
 * sheet's Emirate list for order #57182: "Why i can not see Alain in the list?
 * if it's not there. please make it also on the checkout city /state field".
 *
 * Al Ain is a city of Abu Dhabi, not an emirate. So it is LISTED, and stored
 * as state "Abu Dhabi" (every zone written `AE:Abu Dhabi` keeps matching) and
 * city "Al Ain" (what Tabby, Tamara and Quiqup read as the town). Before this
 * an Al Ain shopper picked Abu Dhabi and the order said nothing of Al Ain, and
 * the Quiqup sheet had no way to book one at all.
 */
beforeEach(function () {
    app(\App\Services\CheckoutLayout::class)->restore();
    app(SettingsService::class)->set(\App\Services\Payments\GatewayCountries::SETTING, json_encode(['cod' => []]));
    PaymentProvider::query()->delete();
    PaymentProvider::create(['id' => 'cod', 'title' => 'Cash on delivery', 'enabled' => true, 'mode' => 'test', 'position' => 0]);
    app(SettingsService::class)->set('cod_fee', 0);
    (new ShippingSeeder())->run();
    ShippingService::flushZones();
    app(\App\Services\CheckoutPage::class)->save(['state_list' => true]);
    SettingsService::forgetMemo();
});

function alainCart(): Cart
{
    $p = Product::create(['slug' => 'alain-' . uniqid(), 'name' => 'Serum', 'status' => 'publish', 'is_visible' => true, 'price' => 5000, 'stock_status' => 'instock']);
    $cart = Cart::create(['token' => bin2hex(random_bytes(16)), 'status' => 'active', 'currency' => 'AED', 'shipping_country' => 'AE']);
    $cart->items()->create(['product_id' => $p->id, 'quantity' => 1, 'unit_price' => 5000]);

    return $cart->fresh('items');
}

function alainBrowser(Cart $cart)
{
    return test()->withCredentials()
        ->withoutMiddleware(Illuminate\Cookie\Middleware\EncryptCookies::class)
        ->withUnencryptedCookie(CartService::COOKIE, $cart->token);
}

it('lists Al Ain in the checkout Emirate list, after Sharjah as the Arabic order puts it', function () {
    expect(array_keys(AddressRegions::optionsWithTowns('AE', true)))
        ->toBe(['Abu Dhabi', 'Sharjah', 'Al Ain', 'Fujairah', 'Umm Al Quwain', 'Dubai', 'Ras Al Khaimah', 'Ajman'])
        // the other countries, and every other list on the shop, are untouched
        ->and(AddressRegions::optionsWithTowns('OM'))->toBe(AddressRegions::options('OM'))
        ->and(array_keys(AddressRegions::options('AE')))->not->toContain('Al Ain');

    $html = alainBrowser(alainCart())->get('/checkout')->assertOk()->getContent();
    expect($html)->toContain('<option value="Al Ain"');
    // MUTATION: put AddressRegions::options back in address-fields-list.blade.php -- red.
});

it('places an Al Ain order as state Abu Dhabi, city Al Ain', function () {
    alainBrowser(alainCart())->post('/checkout/place', [
        'billing_email' => 'ain@example.com', 'billing_phone' => '+971500000000', 'billing_first_name' => 'Ruwaya Saeed',
        'billing_address_1' => 'Villa 3', 'billing_address_2' => 'Al Jimi', 'billing_state' => 'Al Ain',
        'billing_country' => 'AE', 'payment_method' => 'cod',
    ])->assertSessionHasNoErrors();

    expect(Order::latest('id')->first()->shipping_address)->toMatchArray(['city' => 'Al Ain', 'state' => 'Abu Dhabi', 'line2' => 'Al Jimi']);
    // MUTATION: drop the `$kbbTown` city line in CheckoutController::place() -- city is "Abu Dhabi", red.
});

it('prices Al Ain with an Abu Dhabi zone', function () {
    $zone = ShippingZone::create(['name' => 'Abu Dhabi', 'position' => -1]);
    $zone->locations()->create(['type' => 'state', 'code' => 'AE:Abu Dhabi']);
    ShippingService::flushZones();

    expect(app(ShippingService::class)->zoneFor('AE', 'Al Ain')?->id)->toBe($zone->id)
        ->and(app(ShippingService::class)->zoneFor('AE', 'Dubai')?->id)->not->toBe($zone->id);
    // MUTATION: drop the emirateOfTown line in ShippingService::zoneFor() -- red.
});

it('books an Al Ain order with Quiqup as emirate Abu Dhabi, town Al Ain, and offers Al Ain in the sheet', function () {
    Http::preventStrayRequests();
    QuiqupKit::configure('sandbox', 'k', ['test' => ['emails' => [], 'phones' => ['+971501234567'], 'orders' => []]]);

    // the address says Al Ain as its state (old site, OrderEmirate)
    $a = QuiqupKit::order(['ship_emirate' => 'Al Ain', 'shipping_address' => ['first_name' => 'R', 'last_name' => 'A', 'line1' => 'Al Naima, main market', 'city' => '', 'state' => 'Al Ain', 'country' => 'AE', 'phone' => '0501234567']]);
    // no emirate at all, Al Ain picked in the sheet
    $b = QuiqupKit::order(['ship_emirate' => null, 'shipping_address' => ['first_name' => 'R', 'last_name' => 'A', 'line1' => 'Al Naima, main market', 'city' => '', 'state' => '', 'country' => 'AE', 'phone' => '0501234567']]);

    $drafts = app(OrderDraft::class)->drafts([$a->id, $b->id], [], [$b->id => ['emirate' => 'Al Ain']]);

    foreach ($drafts as $d) {
        expect($d['emirate'])->toBe('Abu Dhabi')->and($d['town'])->toBe('Al Ain')
            ->and(collect($d['blocks'])->pluck('field')->all())->not->toContain('emirate');
    }

    expect(QuiqupSettings::sheetEmirates())->toBe(['Abu Dhabi', 'Al Ain', 'Dubai', 'Sharjah', 'Ajman', 'Umm Al Quwain', 'Ras Al Khaimah', 'Fujairah']);
    // MUTATION: drop the canonical() fallback in QuiqupSettings::quiqupEmirate() -- order $a blocks "Choose the emirate", red.
});
