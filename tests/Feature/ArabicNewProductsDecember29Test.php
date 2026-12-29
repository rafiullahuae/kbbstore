<?php

declare(strict_types=1);

/*
 * The owner, 29 December 2026: "i have added some products recently, plz check
 * and assign the skin concerns categories according by excellent research. and
 * give me the patch. and also do the arabic translation for which are missing."
 *
 * What a defect looks like on the shop: a product added since 11 December still
 * English on /ar (name, the paragraph beside the price, the description tab, the
 * <title>); a brand name still English on /ar; an Arabic body that has lost a
 * heading, a bullet or a blank line against its English; a percentage or size
 * dropped; the owner's own Arabic replaced; or a new face product missing from
 * Shop by Skin Concern -- or a scalp, hand or body product filed there, or one
 * of his own links moved.
 *
 * The English each Arabic is checked against is the live page's, fetched on
 * 29 December (tests/Fixtures/new-products-29-dec/english.json).
 *
 * MUTATION: drop the published-row guard in put() -> the owner's Arabic is
 * replaced and the third case is red; drop a </li> or a blank line from any
 * Arabic description -> the first case is red; drop "0.03" or "76" from an
 * Arabic body -> red; add 'seapuri-scalpy-bubble-tonic' to CONCERNS -> the
 * "only face products" case is red; insert with a position -> the owner's-order
 * case is red.
 */

use App\Models\Product;
use App\Services\RecentLocalise\HtmlStructure;
use App\Services\Translation\ArabicStructureRepair;
use App\Services\Translation\TranslationStore;
use App\Support\BlockStructure;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArabicShop;

const LN29_FILE = 'migrations/2028_03_22_100000_arabic_and_skin_concerns_29_december.php';

function ln29Migration(): object
{
    return require database_path(LN29_FILE);
}

function ln29Const(string $name): array
{
    return (new ReflectionClassConstant(ln29Migration(), $name))->getValue();
}

/** slug => [name, short_description, description] of the live English. */
function ln29English(): array
{
    $rows = json_decode((string) file_get_contents(base_path('tests/Fixtures/new-products-29-dec/english.json')), true);

    return array_map(fn (array $r) => ['name' => $r[0], 'short_description' => $r[1], 'description' => $r[2]], $rows);
}

/** The live English as the editor STORES it: a blank line as `<div><br></div>`, not the rendered class. */
function ln29Stored(?string $html): ?string
{
    return $html === null ? null : str_replace(['<div class="kbb-bl"></div>', '<p class="kbb-bl"></p>'], ['<div><br></div>', '<p><br></p>'], $html);
}

function ln29Cat(string $slug): int
{
    return (int) DB::table('categories')->insertGetId(['slug' => $slug, 'name' => $slug, 'path' => $slug, 'created_at' => now(), 'updated_at' => now()]);
}

function ln29Prod(string $slug): int
{
    return Product::create(['slug' => $slug, 'name' => $slug, 'status' => 'publish', 'is_visible' => true, 'price' => 5000, 'stock_status' => 'instock'])->id;
}

it('carries Arabic for every product still English on /ar, tag for tag and number for number with its live English', function () {
    $data = ln29Const('PRODUCTS');
    $english = ln29English();
    expect(array_keys($data))->toBe(array_keys($english))->and(count($data))->toBe(14);

    foreach ($data as $slug => [$name, $short, $desc]) {
        $en = $english[$slug];
        $fields = ['short_description' => $short, 'description' => $desc];

        if ($name !== null) {
            // "<brand in Arabic> - <product>", as every Arabic product name on the shop.
            expect(preg_match('/^\p{Arabic}.* - .*\p{Arabic}/u', $name))->toBe(1, $slug)
                ->and(preg_match('/[A-Za-z]{2}[a-z]|[a-z]{3}/', $name))->toBe(0, $slug); // no English word; "ABCE" and the pack's "100dL" stay as printed
            $fields['name'] = $name;
        }

        foreach ($fields as $field => $value) {
            if ($value === null) {
                expect($field)->not->toBe('short_description', $slug); // every one of these has an English short description

                continue;
            }
            expect(preg_match('/\p{Arabic}/u', $value))->toBe(1, $slug)
                ->and(HtmlStructure::problem((string) $en[$field], $value))->toBeNull($slug.' '.$field)
                ->and(BlockStructure::shape($value))->toBe(BlockStructure::shape((string) $en[$field]), $slug.' '.$field);
            // Every number of the English is in the Arabic (sizes, SPF, percentages, pairs).
            preg_match_all('/\d+(?:\.\d+)?/', strip_tags((string) $en[$field]), $nums);
            foreach (array_unique($nums[0]) as $n) {
                expect(str_contains(strip_tags($value), $n))->toBeTrue("$slug $field lacks $n");
            }
        }

        if ($desc !== null) {
            expect($desc)->toContain('طريقة الاستخدام');
            if (str_contains((string) $en['description'], 'Made in Korea')) {
                expect($desc)->toContain('صُنع في كوريا');
            }
        }
    }

    // Every one was English in all three fields; both new brands get their Arabic.
    foreach ($data as $slug => $row) {
        expect(in_array(null, $row, true))->toBeFalse($slug);
    }
    expect(ln29Const('BRANDS'))->toBe(['By Wishtrend' => 'باي ويشترند', 'REJURAN' => 'ريجوران']);
});

it('files only face products in Shop by Skin Concern, into the seven collections that exist', function () {
    $allowed = ['acne-blemish-care', 'anti-aging', 'hydration-glow', 'oily-skin', 'pigmentation', 'pore-care', 'redness-sensitive-skin'];
    $concerns = ln29Const('CONCERNS');
    expect(count($concerns))->toBe(16);

    foreach ($concerns as $slug => $wants) {
        expect($wants)->not->toBe([], $slug)
            ->and(array_diff($wants, $allowed))->toBe([], $slug)
            ->and(count(array_unique($wants)))->toBe(count($wants), $slug)
            // hair, scalp, lip, body and deodorant are not skin concerns of the face
            ->and(preg_match('/hair|scalp|conditioner|lip-|body|deodorant|hand-cream/', $slug))->toBe(0, $slug);
    }

    // Each translated face product is filed somewhere; the scalp and hand ones are not.
    foreach (array_keys(ln29Const('PRODUCTS')) as $slug) {
        $face = preg_match('/scalp|hand-cream/', $slug) === 0;
        expect(isset($concerns[$slug]))->toBe($face, $slug);
    }
});

it('publishes by slug with the English sha1, never over Arabic the owner typed, and /ar shows Arabic', function () {
    ArabicShop::on();
    $slug = 'rejuran-turnover-ampoule-jumbo';
    $en = ln29English()[$slug];
    $p = Product::create(['slug' => $slug, 'name' => $en['name'], 'status' => 'publish', 'is_visible' => true, 'price' => 6900, 'stock_status' => 'instock',
        'short_description' => ln29Stored($en['short_description']), 'description' => ln29Stored($en['description'])]);
    $owned = Product::create(['slug' => 'biodance-hydro-cera-nol-serum', 'name' => 'Biodance - Hydro Cera-nol Serum', 'status' => 'publish',
        'is_visible' => true, 'price' => 6900, 'stock_status' => 'instock', 'short_description' => 'English short', 'description' => '<p>English</p>']);
    DB::table('translations')->insert(['locale' => 'ar', 'group' => 'products', 'item_id' => $owned->id, 'field' => 'name',
        'value' => 'اسم كتبه المالك', 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
    $before = DB::table('translations')->count();

    ln29Migration()->up();
    TranslationStore::flush();

    [$name, $short, $desc] = ln29Const('PRODUCTS')[$slug];
    $get = fn (int $id, string $f) => DB::table('translations')->where(['locale' => 'ar', 'group' => 'products', 'item_id' => $id, 'field' => $f])->first();

    expect($get($p->id, 'name')->value)->toBe($name)
        ->and($get($p->id, 'name')->status)->toBe('published')
        ->and($get($p->id, 'name')->source_hash)->toBe(sha1($en['name']))
        ->and($get($p->id, 'short_description')->value)->toBe($short)
        ->and($get($p->id, 'description')->value)->toBe($desc)
        ->and($get($p->id, 'description')->source_hash)->toBe(sha1(ln29Stored($en['description'])))
        ->and($get($owned->id, 'name')->value)->toBe('اسم كتبه المالك')
        // ampoule: 3 new; serum: short + description new, name his
        ->and(DB::table('translations')->count())->toBe($before + 5);

    $html = test()->get('/ar/product/'.$slug.'/')->assertOk()->getContent();
    preg_match('#<title>(.*?)</title>#s', $html, $t);
    expect($html)->toContain(e($name))
        ->and($t[1])->toContain('ريجوران')->not->toContain('Turnover Ampoule');

    // Twice: nothing changes. down(): only its own unchanged rows go.
    $snapshot = DB::table('translations')->orderBy('id')->get(['id', 'value', 'status', 'source_hash'])->toArray();
    ln29Migration()->up();
    expect(DB::table('translations')->orderBy('id')->get(['id', 'value', 'status', 'source_hash'])->toArray())->toEqual($snapshot);
    DB::table('translations')->where(['item_id' => $p->id, 'group' => 'products', 'field' => 'description'])->update(['value' => 'عدّله المالك']);
    ln29Migration()->down();
    expect($get($p->id, 'name'))->toBeNull()
        ->and($get($p->id, 'description')->value)->toBe('عدّله المالك')
        ->and($get($owned->id, 'name')->value)->toBe('اسم كتبه المالك');
});

it('is lined up with the stored English: kbb:ar-structure finds nothing to fix', function () {
    $ids = [];
    foreach (ln29English() as $slug => $en) {
        $ids[] = Product::create(['slug' => $slug, 'name' => $en['name'], 'status' => 'publish', 'is_visible' => true, 'price' => 9900,
            'stock_status' => 'instock', 'short_description' => ln29Stored($en['short_description']), 'description' => ln29Stored($en['description'])])->id;
    }
    ln29Migration()->up();
    $scan = ArabicStructureRepair::scan($ids);
    expect($scan['fixable'])->toBe([])->and($scan['human'])->toBe([]);
});

it('adds the Shop by Skin links, keeps the owner\'s own links and order, skips what the shop lacks, and adds nothing the second time', function () {
    $pig = ln29Cat('pigmentation');
    $glow = ln29Cat('hydration-glow');
    $anti = ln29Cat('anti-aging');
    // redness-sensitive-skin is absent here: it must not be created.
    $cats = DB::table('categories')->count();

    $toner = ln29Prod('axis-y-txa-2-5-intensive-brightening-cream');
    $kojic = ln29Prod('biodance-caviar-pdrn-jelly-serum-mist');
    $hair = ln29Prod('seapuri-scalpy-bubble-tonic');
    $purito = ln29Prod('biodance-hydro-cera-nol-serum');

    // The owner already ordered the TXA cream in Pigmentation, position 2.
    DB::table('category_product')->insert(['category_id' => $pig, 'product_id' => $toner, 'category_position' => 2]);

    ln29Migration()->up();
    $link = fn (int $c, int $p) => DB::table('category_product')->where(['category_id' => $c, 'product_id' => $p]);

    expect($link($pig, $toner)->count())->toBe(1)
        ->and($link($pig, $toner)->value('category_position'))->toBe(2)
        ->and(DB::table('category_product')->where('product_id', $toner)->count())->toBe(1)
        ->and($link($glow, $kojic)->count())->toBe(1)
        ->and($link($glow, $kojic)->value('category_position'))->toBeNull()
        ->and($link($anti, $kojic)->count())->toBe(1)
        ->and($link($pig, $kojic)->count())->toBe(0)
        ->and(DB::table('category_product')->where('product_id', $hair)->count())->toBe(0)
        // Cera-nol serum: hydration-glow added, redness skipped (this shop lacks it)
        ->and(DB::table('category_product')->where('product_id', $purito)->count())->toBe(1)
        ->and(DB::table('categories')->count())->toBe($cats);

    $total = DB::table('category_product')->count();
    ln29Migration()->up();
    expect(DB::table('category_product')->count())->toBe($total);
});

it('changes nothing on a shop without the products', function () {
    $tr = DB::table('translations')->count();
    $cp = DB::table('category_product')->count();
    ln29Migration()->up();
    expect(DB::table('translations')->count())->toBe($tr)
        ->and(DB::table('category_product')->count())->toBe($cp);
});
