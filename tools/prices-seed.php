<?php

declare(strict_types=1);

/*
 * Lane PRICES: Prices Updates for the preview, on top of tools/mac-seed.php. Never against a real database.
 * Abib, APRILSKIN and Aromatica with the 35 products the 15 Dec research checked, the migration's own seed of that
 * research, then a SAMPLE second check (screenshots only) so the change badges, ▲/▼ and the email have something
 * to show, and a few Noon / Amazon rows as the Mac runner would send them.
 */

use App\Services\PriceWatch\CheckRunner;
use Illuminate\Support\Facades\DB;

$m = require base_path('database/migrations/2028_03_10_100000_create_price_watch_tables.php');
$seedRows = (new ReflectionClassConstant($m, 'SEED'))->getValue();
$art = static function (array $c): string {
    [$a, $b, $k] = $c;
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 200"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="'.$a.'"/><stop offset="1" stop-color="'.$b.'"/></linearGradient></defs><rect width="200" height="200" fill="url(#g)"/><rect x="74" y="70" width="52" height="96" rx="12" fill="#fff" opacity=".92"/><rect x="88" y="46" width="24" height="26" rx="3" fill="'.$k.'"/></svg>';

    return 'data:image/svg+xml;base64,'.base64_encode($svg);
};
$pal = [['#FCEBD2', '#EFC58A', '#B98545'], ['#E6F3DC', '#B6D9A2', '#6E9A5A'], ['#FFE1EA', '#FFAFC5', '#D9476F'], ['#E2F1E3', '#A3D0A9', '#3B7A4B']];
$brand = [];
foreach (['abib' => 'Abib', 'aprilskin' => 'APRILSKIN', 'aromatica' => 'Aromatica'] as $slug => $name) {
    $brand[$slug] = DB::table('brands')->insertGetId(['name' => $name, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
}
$i = 0;
foreach (array_unique(array_column($seedRows, 0)) as $slug) {
    $b = str_starts_with($slug, 'abib') ? 'abib' : (str_starts_with($slug, 'aromatica') ? 'aromatica' : 'aprilskin');
    $name = ucwords(str_replace('-', ' ', preg_replace('/^(abib|aprilskin|april-skin|aromatica)-/', '', $slug)));
    DB::table('products')->insert(['slug' => $slug, 'name' => $name, 'brand_id' => $brand[$b], 'type' => 'simple', 'status' => 'publish', 'is_visible' => true,
        'price' => (79 + ($i * 7) % 60) * 100, 'sale_price' => $i % 5 === 0 ? (69 + ($i * 7) % 50) * 100 : null, 'stock_status' => 'instock',
        'image' => $art($pal[$i % 4]), 'created_at' => now(), 'updated_at' => now()]);
    $i++;
}

foreach (['price_watch_observations', 'price_watch_checks', 'price_watch_links', 'price_watch_scope'] as $t) {
    DB::table($t)->delete();
}
$seed = (new ReflectionClass($m))->getMethod('seed');
$seed->setAccessible(true);
$seed->invoke($m);

// SAMPLE second check (preview only): the seed's rows, four of them moved.
$first = DB::table('price_watch_checks')->value('id');
$c2 = DB::table('price_watch_checks')->insertGetId(['trigger' => 'scheduled', 'status' => 'done', 'total' => 35, 'processed' => 35, 'found' => 0,
    'started_at' => '2026-12-17 03:30:00', 'heartbeat_at' => '2026-12-17 03:41:00', 'finished_at' => '2026-12-17 03:41:00', 'created_at' => '2026-12-17 03:30:00', 'updated_at' => now()]);
$n = 0;
foreach (DB::table('price_watch_observations')->where('check_id', $first)->get() as $o) {
    $row = (array) $o;
    unset($row['id']);
    $row['check_id'] = $c2;
    $row['observed_at'] = '2026-12-17 03:40:00';
    if ($o->found && $o->price_fils) {
        $n++;
        if ($n === 1) { $row['price_fils'] = (int) $o->price_fils + 900; }
        if ($n === 3) { $row['price_fils'] = (int) $o->price_fils - 550; }
        if ($n === 5) { $row['in_stock'] = false; }
    }
    DB::table('price_watch_observations')->insert($row);
}
// Noon / Amazon as the Mac would send them (sample).
$ids = DB::table('products')->whereIn('brand_id', array_values($brand))->orderBy('id')->limit(3)->pluck('id')->all();
$r = DB::table('price_watch_checks')->insertGetId(['trigger' => 'runner', 'status' => 'done', 'total' => 3, 'processed' => 3, 'found' => 3,
    'started_at' => '2026-12-17 03:00:00', 'heartbeat_at' => '2026-12-17 03:06:00', 'finished_at' => '2026-12-17 03:06:00', 'created_at' => '2026-12-17 03:00:00', 'updated_at' => now()]);
foreach ([[$ids[0], 'noon', 6450, 'noon'], [$ids[1], 'amazon', 7200, 'Amazon.ae'], [$ids[2], 'amazon', 5100, 'Beauty Hub FZE']] as [$pid, $k, $price, $seller]) {
    $url = $k === 'noon' ? 'https://www.noon.com/uae-en/sample/N70000001V/p/' : 'https://www.amazon.ae/dp/B0SAMPLE01';
    DB::table('price_watch_links')->insert(['product_id' => $pid, 'platform' => $k, 'url' => $url, 'external_id' => $k === 'noon' ? 'N70000001V' : 'B0SAMPLE01', 'confirmed' => true, 'created_at' => now(), 'updated_at' => now()]);
    CheckRunner::record($r, $pid, $k, ['found' => true, 'in_stock' => true, 'price_fils' => $price, 'seller' => $seller, 'url' => $url]);
}
echo "prices seeded\n";
