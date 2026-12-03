<?php

declare(strict_types=1);

/*
 * Lane OLP: the landing page beside the Source chip. Run after tools/mac-seed.php by tools/olp-preview.sh; never
 * against a real database.
 *
 *   console:   owner@preview.test / preview-secret-1
 *   owner app: owner@example.com / PIN 482615
 *
 * The newest orders get a source: Google Organic on a product page, Instagram Ads on a sale page, Google Organic on
 * an Arabic product page, Direct on the homepage -- and one stays as an old order with nothing recorded, which shows
 * nothing. Six carts get tracked, the same way; one has no source.
 */

use App\Services\Analytics\Attribution;
use Illuminate\Support\Facades\DB;

\App\Models\AdminUser::updateOrCreate(['email' => 'owner@preview.test'], [
    'name' => 'Preview Owner', 'password' => 'preview-secret-1', 'role' => 'owner',
]);

$today = Attribution::dayNumber();
$plan = [
    ['google', '', '/product/anua-heartleaf-77-soothing-toner-250ml/'],
    ['instagram_ads', 'eid_sale', '/sale/'],
    ['google', '', '/ar/product/'.rawurlencode('تونر-انوا-هارتليف').'/'],
    ['direct', '', '/'],
    [null, '', ''],
    ['google', '', '/brand/beauty-of-joseon/'],
    ['tiktok', '', '/product/cosrx-advanced-snail-96-mucin-power-essence/'],
];

$orders = DB::table('orders')->orderByDesc('id')->limit(count($plan))->pluck('id')->all();
foreach ($orders as $i => $id) {
    [$ch, $cmp, $path] = $plan[$i];
    if ($ch === null) {
        continue;
    }
    $t = Attribution::touch($ch, $ch === 'direct' ? '' : explode('_', $ch)[0].'.com', $cmp !== '' ? 'paid' : '', $cmp, '', $path, $today);
    DB::table('orders')->where('id', $id)->update(Attribution::columns(['f' => $t, 'l' => $ch === 'direct' ? null : $t]));
}

$products = DB::table('products')->orderBy('id')->limit(3)->get(['id', 'price']);
$carts = DB::table('carts')->orderByDesc('id')->limit(6)->pluck('id')->all();
foreach ($carts as $i => $cid) {
    [$ch, $cmp, $path] = $plan[$i];
    $p = $products[$i % count($products)];
    DB::table('cart_items')->insert(['cart_id' => $cid, 'product_id' => $p->id, 'quantity' => 1, 'unit_price' => (int) $p->price, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('carts')->where('id', $cid)->update([
        'ct_ip' => '94.200.'.(10 + $i).'.7', 'ct_net' => '94.200.'.(10 + $i).'.0/24', 'ct_country' => 'AE',
        'ct_ua' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_6 like Mac OS X) AppleWebKit/605.1.15 Version/17.6 Mobile/15E148 Safari/604.1',
        'ct_value' => (int) $p->price, 'ct_added' => 1, 'ct_first_at' => now()->subMinutes(40 + $i * 9), 'ct_last_at' => now()->subMinutes(5 + $i * 9),
        'ct_src' => $ch, 'ct_cmp' => $cmp !== '' ? $cmp : null, 'ct_land' => $ch === null ? null : $path,
    ]);
}

echo "OLP seed: ".count($orders)." orders and ".count($carts)." carts given a source\n";
