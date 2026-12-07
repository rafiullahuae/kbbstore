<?php

declare(strict_types=1);

/*
 * Lane MCB preview: tools/ssb-seed.php's shop (free gifts LIVE, real gift
 * photos, the Super Sale banner on), plus a Medicube category holding the
 * catalogue's Medicube products and a Sunscreens category with no sale banner
 * (the "unchanged" comparison), then the Medicube banner seeded by the lane's
 * own migration -- exactly what the package does on the live shop.
 *   sh tools/mcb-preview.sh 11980 -- never against a real database.
 */

use App\Models\{Brand, Category, Product};

require __DIR__.'/ssb-seed.php';

$web = getenv('KBB_PUBLIC_PATH') ?: public_path();
$imgs = glob(base_path('docs/freebies-options/img/*.webp'));
$rows = json_decode((string) file_get_contents(base_path('storage/catalog/products.json')), true);

$mc = Category::firstOrCreate(['slug' => 'medicube'], ['name' => 'Medicube', 'path' => 'medicube', 'depth' => 0,
    'description' => 'Medicube skincare and beauty devices, authentic and delivered across the UAE.']);
$sun = Category::firstOrCreate(['slug' => 'sunscreens'], ['name' => 'Sunscreens', 'path' => 'sunscreens', 'depth' => 0,
    'description' => 'Light Korean sunscreens for everyday wear.']);
@mkdir($web.'/uploads/mc', 0755, true);
$i = 0;
foreach ($rows as $r) {
    $brand = Brand::firstOrCreate(['slug' => \Illuminate\Support\Str::slug($r['brand'] ?: 'kbb')], ['name' => $r['brand'] ?: 'KBB']);
    $p = Product::where('slug', $r['slug'])->first();
    if (! $p) {
        $src = $imgs[$i % count($imgs)];
        copy($src, $web.'/uploads/mc/'.$i.'-'.basename($src));
        $p = Product::create(['wc_id' => $r['wc_id'], 'slug' => $r['slug'], 'name' => $r['name'], 'brand_id' => $brand->id,
            'type' => 'simple', 'status' => 'publish', 'is_visible' => true, 'price' => $r['price'], 'sale_price' => $r['sale_price'],
            'position' => $r['position'], 'stock_status' => 'instock', 'image' => '/uploads/mc/'.$i.'-'.basename($src)]);
        \App\Support\ImageVariants::generate((string) $p->image);
    }
    if (in_array('Medicube', $r['collections'], true)) {
        $p->categories()->syncWithoutDetaching([$mc->id]);
    } elseif ($i % 3 === 0) {
        $p->categories()->syncWithoutDetaching([$sun->id]);
    }
    $i++;
}

(require base_path('database/migrations/2028_03_04_100000_medicube_category_sale_banner.php'))->up();
// Lane MCC: Medicube's own look (template c1) and the latest Medicube products, as the package moves it.
(require base_path('database/migrations/2028_03_05_100000_medicube_banner_brand_look.php'))->up();
\Illuminate\Support\Facades\Cache::flush();
echo 'medicube banner: '.json_encode(array_keys(\App\Support\CategorySaleBanner::stored(app(\App\Services\SettingsService::class)->all())))."\n";
