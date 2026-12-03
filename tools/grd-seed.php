<?php
// Lane GRD: tools/fg-seed.php's free gifts with their types set (sheet mask = Masks, the three minis = Minis, the
// three full-size products = Full size), so the AED 2,000 range has three gifts in each of two boxes to move up and
// down (FG_SEED=grd-seed.php sh tools/fg-preview.sh <port>). Never against a real database.
require __DIR__.'/fg-seed.php';

use Illuminate\Support\Facades\DB;

$kinds = ['fg-tea-tree-sheet-mask' => 'mask'];
foreach (DB::table('products')->where('slug', 'like', 'fg-%mini')->pluck('slug') as $s) {
    $kinds[$s] = 'mini';
}
foreach (['fg-the-glow-set', 'fg-senka-perfect-whip-fresh-beauty-face-foam', 'fg-rose-pdrn-peptide-glowy-balm-petal-pink'] as $s) {
    $kinds[$s] = 'full';
}
foreach ($kinds as $slug => $kind) {
    $id = DB::table('products')->where('slug', $slug)->value('id');
    DB::table('products')->where('id', $id)->update(['gift_kind' => $kind]);
    DB::table('free_gift_range_items')->where('product_id', $id)->update(['kind' => $kind]);
}
app(\App\Services\FreeGifts::class)->compile();
// fg-seed.php's `on` => true no longer switches it on: a saved `mode` wins over the old switch (FreeGifts::modeOf).
$fg = app(\App\Services\FreeGifts::class);
$fg->saveConfig(['mode' => 'live'] + $fg->config());
\Illuminate\Support\Facades\Cache::flush();
echo 'grd: types set on '.count($kinds)." gifts\n";
