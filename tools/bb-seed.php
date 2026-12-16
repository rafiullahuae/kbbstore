<?php
/* Seed the brand banner preview: an owner to sign in as, the seven brands and
   sixteen products the banners point at, then the banner rows themselves
   (re-running the seed migration now that the products exist). */

use App\Models\Brand;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

\App\Models\AdminUser::firstOrCreate(['email' => 'owner@preview.test'], [
    'name' => 'Preview Owner', 'password' => 'preview-secret-1', 'role' => 'owner',
]);

$names = ['anua' => 'Anua', 'medicube' => 'Medicube', 'numbuzin' => 'numbuzin', 'arencia' => 'Arencia',
    'biodance' => 'Biodance', 'vt-cosmetics' => 'VT', 'celimax' => 'celimax'];
$seed = json_decode(file_get_contents(resource_path('brand-banners/seed.json')), true);

foreach ($seed as $i => $r) {
    $b = Brand::firstOrCreate(['slug' => $r['brand']], ['name' => $names[$r['brand']], 'position' => $i]);
    Product::firstOrCreate(['slug' => $r['slug']], [
        'name' => $names[$r['brand']].' '.$r['title'], 'sku' => 'BB-'.$i, 'brand_id' => $b->id,
        'type' => 'simple', 'status' => 'publish', 'is_visible' => true, 'price' => 9900,
        'stock_status' => 'instock',
    ]);
}

DB::table('brand_banners')->delete();
(require database_path('migrations/2028_03_16_100100_brand_banners_seed.php'))->up();
echo DB::table('brand_banners')->where('active', true)->count()." active brand banners\n";
