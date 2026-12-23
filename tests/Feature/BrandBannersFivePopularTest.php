<?php

declare(strict_types=1);

use App\Models\Brand;
use App\Models\BrandBanner;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * Brand banners: five more, for popular brands that had none (the owner,
 * 23 Dec 2026). COSRX, Beauty of Joseon, Laneige, Dr. Althea and AXIS-Y.
 */
function bb5Migration(): object
{
    return require database_path('migrations/2028_03_20_100000_brand_banners_five_popular.php');
}

function bb5Product(string $slug, string $brand): int
{
    $b = Brand::firstOrCreate(['slug' => $brand], ['name' => strtoupper($brand), 'position' => 1]);

    return Product::create([
        'name' => $slug, 'slug' => $slug, 'sku' => 'BB5-'.uniqid(), 'brand_id' => $b->id, 'type' => 'simple',
        'status' => 'publish', 'is_visible' => true, 'price' => 9900, 'stock_status' => 'instock',
    ])->id;
}

it('adds the five banners at the end of the rotation, switched on, for products the shop has', function () {
    BrandBanner::query()->delete();
    $old = bb5Product('anua-old-'.uniqid(), 'anua');
    DB::table('brand_banners')->insert(['product_id' => $old, 'word' => 'OLD', 'title' => 'Old', 'side' => '', 'description' => '',
        'tags' => '[]', 'colors' => '[]', 'image' => 'uploads/brand-banners/p-x.webp', 'image_w' => 1, 'image_h' => 1,
        'small' => false, 'elements' => '[]', 'active' => true, 'position' => 7, 'created_at' => now(), 'updated_at' => now()]);

    $ids = [
        'cosrx-advanced-snail-96-mucin-power-essence-100ml' => bb5Product('cosrx-advanced-snail-96-mucin-power-essence-100ml', 'cosrx'),
        'beauty-of-joseon-relief-sun-rice-probiotics-spf50-pa-50ml' => bb5Product('beauty-of-joseon-relief-sun-rice-probiotics-spf50-pa-50ml', 'beauty-of-joseon'),
        'laneige-lip-sleeping-mask-20g' => bb5Product('laneige-lip-sleeping-mask-20g', 'laneige'),
        'dr-althea-345-relief-cream' => bb5Product('dr-althea-345-relief-cream', 'dr-althea'),
        // AXIS-Y's product is missing here: its banner must be skipped, not added unlinked.
    ];

    bb5Migration()->up();

    $new = BrandBanner::query()->where('word', '!=', 'OLD')->orderBy('position')->get();
    expect($new->pluck('product_id')->all())->toBe(array_values($ids))
        ->and($new->pluck('position')->all())->toBe([8, 9, 10, 11])
        ->and($new->every(fn ($b) => (bool) $b->active))->toBeTrue()
        ->and($new->pluck('word')->all())->toBe(['REPAIR', 'SHIELD', 'KISS', 'CALM']);

    // Running it again adds nothing (a product that has a banner is left alone).
    bb5Migration()->up();
    expect(BrandBanner::query()->count())->toBe(5);
});

it('ships every product picture it names, at the size it declares, with a see-through background', function () {
    // The owner, 23 Dec: "super refined cropping, with no product cut from inside
    // and no outer leftover edges". Corners are clear (no white box left behind)
    // and the middle of the product is solid (nothing cut from inside).
    $src = (string) file_get_contents(database_path('migrations/2028_03_20_100000_brand_banners_five_popular.php'));
    preg_match_all("/'image' => '(p-[a-z0-9-]+\\.webp)'.*?'image_w' => (\\d+), 'image_h' => (\\d+)/", $src, $m, PREG_SET_ORDER);
    expect($m)->toHaveCount(5);

    foreach ($m as [, $file, $w, $h]) {
        $path = resource_path('brand-banners/'.$file);
        expect(is_file($path))->toBeTrue()
            ->and(array_slice(getimagesize($path), 0, 2))->toBe([(int) $w, (int) $h]);

        $im = imagecreatefromwebp($path);
        $alpha = fn (int $x, int $y): int => (imagecolorat($im, $x, $y) >> 24) & 0x7F; // 0 opaque .. 127 clear
        $W = imagesx($im) - 1;
        $H = imagesy($im) - 1;

        foreach ([[0, 0], [$W, 0], [0, $H], [$W, $H]] as [$x, $y]) {
            expect($alpha($x, $y))->toBe(127, "$file corner $x,$y");
        }

        foreach ([.35, .5, .65] as $fy) {
            expect($alpha(intdiv($W, 2), (int) round($H * $fy)))->toBe(0, "$file centre at $fy");
        }
    }

    // A migration may not read a class the same package changes (2.60.730).
    expect($src)->not->toContain('seed.json')->not->toContain('BrandBanners::');
});
