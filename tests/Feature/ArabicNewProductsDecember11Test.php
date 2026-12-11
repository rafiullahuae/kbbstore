<?php

declare(strict_types=1);

/*
 * The owner, 11 December 2026: "please check the recent products i have added,
 * do the arabic translation please."
 *
 * What a defect looks like on the shop: a product added since 6 December still
 * English on /ar (name, the paragraph beside the price, the description tab, the
 * <title> a search engine reads); an Arabic body that has lost a heading, a
 * bullet or a blank line against its English; a size, SPF or percentage dropped;
 * or the owner's own Arabic replaced.
 *
 * The English each Arabic is checked against is the live page's, fetched on
 * 11 December (tests/Fixtures/new-products-11-dec/english.json).
 *
 * MUTATION: drop the published-row guard in put() -> the third case is red;
 * drop a </li> or a blank line from any Arabic description -> the first case is
 * red; drop "SPF 50+" or a size from an Arabic body -> the first case is red.
 */

use App\Models\Product;
use App\Services\RecentLocalise\HtmlStructure;
use App\Services\Translation\ArabicStructureRepair;
use App\Services\Translation\TranslationStore;
use App\Support\BlockStructure;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArabicShop;

const LN11_FILE = 'migrations/2028_03_08_100000_arabic_new_products_11_december.php';

function ln11Migration(): object
{
    return require database_path(LN11_FILE);
}

function ln11Products(): array
{
    return (new ReflectionClassConstant(ln11Migration(), 'PRODUCTS'))->getValue();
}

/** slug => [name, short_description, description] of the live English, as stored. */
function ln11English(): array
{
    $rows = json_decode((string) file_get_contents(base_path('tests/Fixtures/new-products-11-dec/english.json')), true);

    return array_map(fn (array $r) => ['name' => $r[0], 'short_description' => $r[1], 'description' => $r[2]], $rows);
}

it('carries Arabic for every product still English on /ar, tag for tag and number for number with its live English', function () {
    $data = ln11Products();
    $english = ln11English();
    expect(array_keys($data))->toBe(array_keys($english))->and(count($data))->toBe(8);

    foreach ($data as $slug => [$name, $short, $desc]) {
        $en = $english[$slug];
        $fields = ['short_description' => $short, 'description' => $desc];

        if ($name !== null) {
            expect(preg_match('/^\p{Arabic}.* - .*\p{Arabic}/u', $name))->toBe(1, $slug)
                ->and(preg_match('/[A-Za-z]{2}[a-z]|[a-z]{3}/', $name))->toBe(0, $slug);
            $fields['name'] = $name;
        }

        foreach ($fields as $field => $value) {
            if ($value === null) {
                continue;
            }
            expect(preg_match('/\p{Arabic}/u', $value))->toBe(1, $slug)
                ->and(HtmlStructure::problem((string) $en[$field], $value))->toBeNull($slug.' '.$field)
                ->and(BlockStructure::shape($value))->toBe(BlockStructure::shape((string) $en[$field]), $slug.' '.$field);
            preg_match_all('/\d+(?:\.\d+)?/', strip_tags((string) $en[$field]), $nums);
            foreach (array_unique($nums[0]) as $n) {
                expect(str_contains(strip_tags($value), $n))->toBeTrue("$slug $field lacks $n");
            }
        }

        if ($desc !== null) {
            expect($desc)->toContain('طريقة الاستخدام')->toContain('صُنع في كوريا');
        }
    }

    // The lip mask and the AGE-R X2 Pink already had Arabic name and description: only the short travels.
    foreach (['medicube-pdrn-lip-sleeping-mask', 'medicube-age-r-booster-pro-x2-pink'] as $slug) {
        expect($data[$slug][0])->toBeNull()->and($data[$slug][2])->toBeNull()->and($data[$slug][1])->not->toBeNull();
    }
});

it('publishes by slug with the English sha1, never over Arabic the owner typed, and /ar shows Arabic', function () {
    ArabicShop::on();
    $slug = 'axis-y-txa-2-5-intensive-brightening-cream';
    $en = ln11English()[$slug];
    $p = Product::create(['slug' => $slug, 'name' => $en['name'], 'status' => 'publish', 'is_visible' => true, 'price' => 6900, 'stock_status' => 'instock',
        'short_description' => $en['short_description'], 'description' => $en['description']]);
    $owned = Product::create(['slug' => 'medicube-pdrn-pink-peptide-glow-mist', 'name' => 'Medicube - PDRN Pink Peptide Glow Mist', 'status' => 'publish',
        'is_visible' => true, 'price' => 6900, 'stock_status' => 'instock', 'short_description' => 'English short', 'description' => '<p>English</p>']);
    DB::table('translations')->insert(['locale' => 'ar', 'group' => 'products', 'item_id' => $owned->id, 'field' => 'name',
        'value' => 'اسم كتبه المالك', 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
    $before = DB::table('translations')->count();

    ln11Migration()->up();
    TranslationStore::flush();

    [$name, $short, $desc] = ln11Products()[$slug];
    $get = fn (int $id, string $f) => DB::table('translations')->where(['locale' => 'ar', 'group' => 'products', 'item_id' => $id, 'field' => $f])->first();

    expect($get($p->id, 'name')->value)->toBe($name)
        ->and($get($p->id, 'name')->status)->toBe('published')
        ->and($get($p->id, 'name')->source_hash)->toBe(sha1($en['name']))
        ->and($get($p->id, 'short_description')->value)->toBe($short)
        ->and($get($p->id, 'description')->value)->toBe($desc)
        ->and($get($p->id, 'description')->source_hash)->toBe(sha1($en['description']))
        ->and($get($owned->id, 'name')->value)->toBe('اسم كتبه المالك')
        // cream: 3 new; mist: short + description new, name his
        ->and(DB::table('translations')->count())->toBe($before + 5);

    $html = test()->get('/ar/product/'.$slug.'/')->assertOk()->getContent();
    preg_match('#<title>(.*?)</title>#s', $html, $t);
    expect($html)->toContain(e($name))
        ->and($t[1])->toContain('أكسيس-واي')->not->toContain('Brightening Cream');

    $snapshot = DB::table('translations')->orderBy('id')->get(['id', 'value', 'status', 'source_hash'])->toArray();
    ln11Migration()->up();
    expect(DB::table('translations')->orderBy('id')->get(['id', 'value', 'status', 'source_hash'])->toArray())->toEqual($snapshot);
    DB::table('translations')->where(['item_id' => $p->id, 'group' => 'products', 'field' => 'description'])->update(['value' => 'عدّله المالك']);
    ln11Migration()->down();
    expect($get($p->id, 'name'))->toBeNull()
        ->and($get($p->id, 'description')->value)->toBe('عدّله المالك')
        ->and($get($owned->id, 'name')->value)->toBe('اسم كتبه المالك');
});

it('is lined up with the stored English: kbb:ar-structure finds nothing to fix', function () {
    $ids = [];
    foreach (ln11English() as $slug => $en) {
        $ids[] = Product::create(['slug' => $slug, 'name' => $en['name'], 'status' => 'publish', 'is_visible' => true, 'price' => 9900,
            'stock_status' => 'instock', 'short_description' => $en['short_description'], 'description' => $en['description']])->id;
    }
    ln11Migration()->up();
    $scan = ArabicStructureRepair::scan($ids);
    expect($scan['fixable'])->toBe([])->and($scan['human'])->toBe([]);
});

it('changes nothing on a shop without the products', function () {
    $tr = DB::table('translations')->count();
    ln11Migration()->up();
    expect(DB::table('translations')->count())->toBe($tr);
});
