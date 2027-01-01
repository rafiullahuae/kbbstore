<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\Product;
use App\Services\SearchBoosts;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/*
 * Store -> Site Search -> Custom Search (the owner, 1 January 2027):
 *
 *   "people searched on our website Hair serum, and we have 6-8 products, but
 *    VT hair serum had the exact name and appeared in search, the rest should
 *    also appear ... if keyword people type long but having our set words,
 *    like Best Hair serum ... the additional results which we set should come
 *    as mixed."
 *
 * WHAT THE DEFECT LOOKED LIKE ON THE SHOP. "hair serum" found only the one
 * product with both words in its name (VT); the shop's other hair serums
 * ("Argan Oil Hair Treatment", "Rosemary Root Enhancer") never appeared, and
 * there was no way to make them appear.
 *
 * MUTATION NOTES:
 *   - firedLength() matching the whole query only        -> "long search" red.
 *   - sameWord() without the plural arm                   -> "hair serums" red.
 *   - withBoosts() dropping visible()                     -> "hidden product" red.
 *   - applyFacets() without orWhereIn                     -> "results page" red.
 *   - keyPart() omitted from the suggest cache key        -> "next search" red.
 *   - the search.boosts rules removed                     -> "support refused" red.
 */

function csProduct(string $name, array $extra = []): Product
{
    return Product::create($extra + [
        'name' => $name, 'slug' => 'cs-'.uniqid(), 'price' => 5000,
        'status' => 'publish', 'is_visible' => true, 'stock_status' => 'instock', 'type' => 'simple',
    ]);
}

function csRule(array $terms, array $ids, string $placement = 'mixed', string $match = 'contains', bool $on = true): int
{
    $id = DB::table('search_boosts')->insertGetId(['terms' => json_encode($terms), 'product_ids' => json_encode($ids),
        'placement' => $placement, 'match' => $match, 'enabled' => $on, 'created_at' => now(), 'updated_at' => now()]);
    SearchBoosts::flush();

    return $id;
}

function csAdmin(string $role = 'owner'): AdminUser
{
    return AdminUser::create(['name' => 'CS '.$role, 'email' => 'cs-'.$role.'-'.uniqid().'@example.test', 'password' => 'secret-secret', 'role' => $role]);
}

function csPanel($test, string $q): array
{
    foreach ($test->getJson('/api/search?q='.urlencode($q))->assertOk()->json('groups') as $g) {
        if ($g['key'] === 'products') {
            return array_column($g['items'], 'label');
        }
    }

    return [];
}

beforeEach(fn () => Cache::flush());

it('fires on the phrase inside a longer search, plurals and punctuation, never on a run-together word', function () {
    $f = fn (string $q, string $p, string $m = 'contains') => SearchBoosts::phraseFires($q, $p, $m);

    expect($f('Hair serum', 'hair serum'))->toBeTrue()
        ->and($f('best hair serum', 'hair serum'))->toBeTrue()
        ->and($f('HAIR-SERUM for dry hair!', 'hair serum'))->toBeTrue()
        ->and($f('hair serums', 'hair serum'))->toBeTrue()
        ->and($f('makeup brushes', 'makeup brush'))->toBeTrue()
        ->and($f('hairserum', 'hair serum'))->toBeFalse()
        ->and($f('hair and serum', 'hair serum'))->toBeFalse()
        ->and($f('serum', 'hair serum'))->toBeFalse()
        ->and($f('best hair serum', 'hair serum', 'exact'))->toBeFalse()
        ->and($f('Hair  Serum', 'hair serum', 'exact'))->toBeTrue()
        ->and($f('أفضل سيروم للشعر', 'سيروم للشعر'))->toBeTrue()
        ->and($f('سيروم للشعر', 'سيرُوم للشّعر'))->toBeTrue();
});

it('mixes the chosen products into the search panel: the real match stays first, the rest alternate', function () {
    $vt = csProduct('VT Hair Serum');
    $argan = csProduct('Argan Oil Hair Treatment');
    $rose = csProduct('Rosemary Root Enhancer');
    csProduct('Snail Cream');

    // Before: "best hair serum" found nothing at all (every word must match).
    expect(csPanel($this, 'best hair serum'))->toBe([]);

    csRule(['hair serum', 'hair oil'], [$argan->id, $rose->id, $vt->id]);

    expect(csPanel($this, 'best hair serum'))->toBe(['VT Hair Serum', 'Argan Oil Hair Treatment', 'Rosemary Root Enhancer'])
        ->and(csPanel($this, 'Hair Serums'))->toContain('Argan Oil Hair Treatment')
        ->and(csPanel($this, 'snail cream'))->toBe(['Snail Cream']);
});

it('puts them first or after when the rule says so, and shows them even when the search found nothing', function () {
    $vt = csProduct('VT Hair Serum');
    $argan = csProduct('Argan Oil Hair Treatment');
    $rule = csRule(['hair serum'], [$argan->id], 'first');

    expect(csPanel($this, 'hair serum'))->toBe(['Argan Oil Hair Treatment', 'VT Hair Serum']);

    DB::table('search_boosts')->where('id', $rule)->update(['placement' => 'after', 'updated_at' => now()->addSecond()]);
    SearchBoosts::flush();
    expect(csPanel($this, 'hair serum'))->toBe(['VT Hair Serum', 'Argan Oil Hair Treatment']);

    csRule(['scalp tonic'], [$argan->id]);
    expect(csPanel($this, 'scalp tonic'))->toBe(['Argan Oil Hair Treatment']);
});

it('never shows a hidden, drafted or deleted product, whatever the rule names', function () {
    $vt = csProduct('VT Hair Serum');
    $hidden = csProduct('Hidden Hair Oil', ['is_visible' => false]);
    $draft = csProduct('Draft Hair Oil', ['status' => 'draft']);
    csRule(['hair serum'], [$hidden->id, $draft->id, 999999]);

    expect(csPanel($this, 'hair serum'))->toBe(['VT Hair Serum']);
    $this->get('/shop/?s='.urlencode('hair serum'))->assertOk()->assertDontSee('Hidden Hair Oil')->assertDontSee('Draft Hair Oil');
});

it('adds them to the full results page too, filters still applying, first placement in the owner order', function () {
    $vt = csProduct('VT Hair Serum');
    $argan = csProduct('Argan Oil Hair Treatment');
    $rose = csProduct('Rosemary Root Enhancer');

    $this->get('/shop/?s='.urlencode('hair serum'))->assertOk()->assertSee('VT Hair Serum')->assertDontSee('Argan Oil Hair Treatment');

    csRule(['hair serum'], [$rose->id, $argan->id], 'first');
    $html = (string) $this->get('/shop/?s='.urlencode('best hair serum'))->assertOk()->getContent();

    expect($html)->toContain('Argan Oil Hair Treatment')->toContain('Rosemary Root Enhancer')->toContain('VT Hair Serum');
    $body = substr($html, (int) strpos($html, '<main'));
    expect(strpos($body, 'Rosemary Root Enhancer'))->toBeLessThan(strpos($body, 'Argan Oil Hair Treatment'))
        ->and(strpos($body, 'Argan Oil Hair Treatment'))->toBeLessThan(strpos($body, 'VT Hair Serum'));
});

it('takes effect on the next search after a save, and leaves every search key alone while there are no rules', function () {
    expect(SearchBoosts::keyPart())->toBe('');
    $vt = csProduct('VT Hair Serum');
    $argan = csProduct('Argan Oil Hair Treatment');
    expect(csPanel($this, 'hair serum'))->toBe(['VT Hair Serum']);

    $this->actingAs(csAdmin(), 'admin');
    $id = $this->postJson('/admin-api/search-boosts', ['terms' => ['hair serum'], 'product_ids' => [$argan->id]])->assertOk()->json('id');
    expect(csPanel($this, 'hair serum'))->toBe(['VT Hair Serum', 'Argan Oil Hair Treatment']);

    $this->postJson('/admin-api/search-boosts/'.$id.'/toggle', ['enabled' => false])->assertOk();
    expect(csPanel($this, 'hair serum'))->toBe(['VT Hair Serum']);

    $this->postJson('/admin-api/search-boosts/'.$id.'/toggle', ['enabled' => true])->assertOk();
    $this->deleteJson('/admin-api/search-boosts/'.$id)->assertOk();
    expect(csPanel($this, 'hair serum'))->toBe(['VT Hair Serum']);
});

it('stores only what it checked: phrases cleaned and de-duplicated, real products, known options', function () {
    $a = csProduct('Argan Oil Hair Treatment');
    $this->actingAs(csAdmin(), 'admin');

    $this->postJson('/admin-api/search-boosts', ['terms' => [], 'product_ids' => [$a->id]])->assertStatus(422);
    $this->postJson('/admin-api/search-boosts', ['terms' => ['hair serum'], 'product_ids' => []])->assertStatus(422);
    $this->postJson('/admin-api/search-boosts', ['terms' => ['hair serum'], 'product_ids' => [999999]])->assertStatus(422);

    $id = $this->postJson('/admin-api/search-boosts', ['terms' => ['  Hair   Serum ', 'hair serum', '<b>hair oil</b>', '!!!'],
        'product_ids' => [$a->id, $a->id, 999999, 'x'], 'placement' => 'sideways', 'match' => 'regex', 'name' => '<script>x</script>Hair'])
        ->assertOk()->json('id');

    $row = DB::table('search_boosts')->find($id);
    expect(json_decode($row->terms, true))->toBe(['Hair Serum', 'hair oil'])
        ->and(json_decode($row->product_ids, true))->toBe([$a->id])
        ->and($row->placement)->toBe('mixed')->and($row->match)->toBe('contains')
        ->and($row->name)->toBe('xHair');

    $list = $this->getJson('/admin-api/search-boosts')->assertOk()->json('rules');
    expect($list[0]['terms'])->toBe(['Hair Serum', 'hair oil'])->and($list[0]['products'][0]['name'])->toBe('Argan Oil Hair Treatment');

    $this->putJson('/admin-api/search-boosts/999999', ['terms' => ['x'], 'product_ids' => [$a->id]])->assertNotFound();
});

it('is for the owner, managers and editors only, and never reachable signed out', function () {
    $a = csProduct('Argan Oil Hair Treatment');
    $id = csRule(['hair serum'], [$a->id]);

    $this->getJson('/admin-api/search-boosts')->assertUnauthorized();

    $this->actingAs(csAdmin('support'), 'admin');
    $this->getJson('/admin-api/search-boosts')->assertForbidden();
    $this->postJson('/admin-api/search-boosts', ['terms' => ['x'], 'product_ids' => [$a->id]])->assertForbidden();
    $this->deleteJson('/admin-api/search-boosts/'.$id)->assertForbidden();

    $this->actingAs(csAdmin('editor'), 'admin');
    $this->getJson('/admin-api/search-boosts')->assertOk();
});

it('shows what a shopper sees in "Try a search", marking the added products', function () {
    $vt = csProduct('VT Hair Serum');
    $a = csProduct('Argan Oil Hair Treatment');
    $id = csRule(['hair serum'], [$a->id]);
    $this->actingAs(csAdmin(), 'admin');

    $j = $this->getJson('/admin-api/search-boosts/preview?q='.urlencode('best hair serum'))->assertOk()->json();
    expect($j['rules'])->toBe([$id])
        ->and(array_column($j['products'], 'label'))->toBe(['VT Hair Serum', 'Argan Oil Hair Treatment'])
        ->and(array_column($j['products'], 'added'))->toBe([false, true]);
});

it('keeps the screen flat: the same queries with 3 rules as with 40', function () {
    $ps = collect(range(1, 6))->map(fn ($i) => csProduct('Flat Product '.$i));
    $this->actingAs(csAdmin(), 'admin');

    $count = function (int $n) use ($ps) {
        DB::table('search_boosts')->delete();
        for ($i = 0; $i < $n; $i++) {
            csRule(['phrase '.$i], $ps->pluck('id')->shuffle()->take(3)->all());
        }
        $this->getJson('/admin-api/search-boosts')->assertOk(); // warm: signs the admin in
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/admin-api/search-boosts')->assertOk();
        $q = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $q;
    };

    expect($count(40))->toBe($count(3));
});

it('is a Site Search tab, drawn once', function () {
    $app = (string) file_get_contents(resource_path('views/admin/app.blade.php'));
    expect(substr_count($app, "@include('admin.partials.custom-search-screen')"))->toBe(1)
        ->and(substr_count($app, 'data-sstab="custom">Custom Search</button>'))->toBe(1)
        ->and(substr_count((string) file_get_contents(base_path('routes/web.php')), "require __DIR__.'/search-boosts-admin.php';"))->toBe(1);
});

it('costs nothing on a warm cache: the same statements with rules as without', function () {
    /*
     * The rules are compiled once and kept until the next save, so a search
     * only ever pays for them on a cold cache. MUTATION: drop the
     * rememberForever in SearchBoosts::compiled() and the second count grows.
     */
    csProduct('VT Hair Serum');
    $count = function () {
        $this->get('/shop/?s=toner')->assertOk(); // warm
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/shop/?s=toner')->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    };

    $without = $count();
    csRule(['hair serum'], [1]);
    expect($count())->toBe($without);
});
