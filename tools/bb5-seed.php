<?php
// Preview only: the five new brand banners on their own products, switch on.
use Illuminate\Support\Facades\DB;
$base = (array) DB::table('products')->where('status', 'publish')->where('is_visible', true)->first();
$names = ['cosrx-advanced-snail-96-mucin-power-essence-100ml' => ['COSRX', 'cosrx'], 'beauty-of-joseon-relief-sun-rice-probiotics-spf50-pa-50ml' => ['Beauty of Joseon', 'beauty-of-joseon'],
  'laneige-lip-sleeping-mask-20g' => ['LANEIGE', 'laneige'], 'dr-althea-345-relief-cream' => ['Dr. Althea', 'dr-althea'], 'axis-y-dark-spot-correcting-glow-serum' => ['AXIS-Y', 'axis-y']];
foreach ($names as $slug => [$bn, $bs]) {
  $bid = DB::table('brands')->where('slug', $bs)->value('id') ?? DB::table('brands')->insertGetId(['name' => $bn, 'slug' => $bs, 'created_at' => now(), 'updated_at' => now()]);
  if (! DB::table('products')->where('slug', $slug)->exists()) { $r = $base; unset($r['id']); $r['slug'] = $slug; $r['name'] = $slug; $r['brand_id'] = $bid; foreach (['wc_id','sku'] as $u) if (array_key_exists($u, $r)) $r[$u] = null; DB::table('products')->insert($r); }
  else DB::table('products')->where('slug', $slug)->update(['brand_id' => $bid, 'status' => 'publish', 'is_visible' => true]);
}
DB::table('brand_banners')->update(['active' => false]);
(require base_path('database/migrations/2028_03_20_100000_brand_banners_five_popular.php'))->up();
(require base_path('database/migrations/2028_03_20_110000_brand_banners_ingredient_pictures.php'))->up();
app(\App\Services\SettingsService::class)->set(\App\Services\BrandBanners::SWITCH, '1');
\Illuminate\Support\Facades\Cache::flush();
echo DB::table('brand_banners')->where('active', true)->count(), " live\n";
