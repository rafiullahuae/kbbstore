<?php
// (4 Dec 2026) paid first, details later: the oac shop, the card (Stripe) offered beside cash on delivery, Tabby and
// Tamara, and Aisha's paid Apple Pay order left with NO address and no phone, as a wallet order now can be.
require __DIR__.'/oac-seed.php';
foreach (['stripe' => ['secret_key' => 'sk_test_preview000', 'publishable_key' => 'pk_test_preview000'],
    'tabby' => ['public_key' => 'pk_test_prev', 'secret_key' => 'sk_test_prev', 'merchant_code' => 'kbb'],
    'tamara' => ['api_token' => 'preview-token', 'notification_token' => 'preview-n']] as $id => $cfg) {
    $row = \App\Models\PaymentProvider::firstOrNew(['id' => $id]);
    $row->forceFill(['title' => ['stripe' => 'Credit / debit card', 'tabby' => 'Tabby', 'tamara' => 'Tamara'][$id], 'enabled' => true, 'mode' => 'test', 'position' => 2]);
    $row->config = $cfg;
    $row->save();
}
$o = \App\Models\Order::where('order_number', trim((string) file_get_contents(storage_path('framework/testing/oac-order.txt'))))->firstOrFail();
$o->forceFill(['phone' => null, 'shipping_address' => ['first_name' => 'Aisha', 'last_name' => 'Khan', 'line1' => '', 'line2' => '', 'city' => '', 'state' => '', 'country' => 'AE', 'phone' => null]])->save();
file_put_contents(storage_path('framework/testing/cpf-pid.txt'), (string) \App\Models\Product::where('status', 'publish')->where('stock_status', 'instock')->value('id'));
// Apple Pay and Google Pay offered, and the Apple Pay row in the payment list on, so tools/cpf-wallet-run.cjs drives both copies.
app(\App\Services\SettingsService::class)->set(\App\Services\Payments\Wallets::SETTING_KEY, 'apple_pay,google_pay');
app(\App\Services\CheckoutPage::class)->save(['lo_apple_row' => '1']);
