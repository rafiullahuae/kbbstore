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

it('gives each new banner pictures of its own ingredients, and leaves an edited banner alone', function () {
    // The owner, 23 Dec 2026: "i need the element different, did u make research
    // on the products?" 2.60.733 borrowed older banners' pictures: lilies and lotus
    // beside a snail essence, peony and daisy beside a rice sunscreen.
    BrandBanner::query()->delete();
    $slugs = [
        'cosrx-advanced-snail-96-mucin-power-essence-100ml' => 'cosrx',
        'beauty-of-joseon-relief-sun-rice-probiotics-spf50-pa-50ml' => 'beauty-of-joseon',
        'laneige-lip-sleeping-mask-20g' => 'laneige',
        'dr-althea-345-relief-cream' => 'dr-althea',
        'axis-y-dark-spot-correcting-glow-serum' => 'axis-y',
    ];
    $ids = [];
    foreach ($slugs as $slug => $brand) {
        $ids[$slug] = bb5Product($slug, $brand);
    }
    bb5Migration()->up();

    // The owner changes Dr. Althea's pictures himself before the update arrives.
    $mine = json_encode([['src' => 'uploads/brand-banners/peony.webp', 'iw' => 400, 'ih' => 317, 'x' => 30, 'y' => 60, 's' => 16, 'r' => 0, 'd' => 9, 'blur' => 0, 'op' => 1]]);
    DB::table('brand_banners')->where('product_id', $ids['dr-althea-345-relief-cream'])->update(['elements' => $mine]);

    (require database_path('migrations/2028_03_20_110000_brand_banners_ingredient_pictures.php'))->up();

    $pics = fn (string $slug) => array_map(fn ($e) => basename($e['src']),
        json_decode((string) DB::table('brand_banners')->where('product_id', $ids[$slug])->value('elements'), true));

    expect($pics('cosrx-advanced-snail-96-mucin-power-essence-100ml'))->toBe(['drop-a.webp', 'drop-b.webp', 'drop-a.webp'])
        ->and($pics('beauty-of-joseon-relief-sun-rice-probiotics-spf50-pa-50ml'))->toContain('rice-stalk.webp')->not->toContain('peony.webp')
        ->and($pics('laneige-lip-sleeping-mask-20g'))->toContain('strawberry.webp')
        ->and($pics('axis-y-dark-spot-correcting-glow-serum'))->toContain('rice-stalk.webp')->not->toContain('lime.webp')
        ->and(DB::table('brand_banners')->where('product_id', $ids['dr-althea-345-relief-cream'])->value('elements'))->toBe($mine)
        ->and(DB::table('brand_banners')->where('product_id', $ids['axis-y-dark-spot-correcting-glow-serum'])->value('description'))->toContain('sea-buckthorn');

    foreach (['rice-stalk.webp', 'strawberry.webp'] as $f) {
        $im = imagecreatefromwebp(resource_path('brand-banners/'.$f));
        expect((imagecolorat($im, 0, 0) >> 24) & 0x7F)->toBe(127, "$f has a clear background");
    }
});
