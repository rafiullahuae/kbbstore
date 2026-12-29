<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\Post;
use App\Models\Product;
use App\Services\SeoDesk\SeoDesk;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\SeoDeskCovers;

/**
 * Store -> SEO Desk (17 December 2026).
 *
 * The researcher (the owner's Claude, weekly) reads only the public shop. Its
 * round reaches the desk by itself with the one key the owner makes on the
 * desk ("the claude should take care of such thing"), or as a file he drops.
 * NOTHING in a round changes the shop: every article, internal link and Google
 * title waits on the owner's tap.
 */
// Every article now carries a cover (29 Dec 2026), written under public_path(): a throwaway web root per test.
beforeEach(function () {
    $this->sdWeb = SeoDeskCovers::useTempWebRoot();
});

afterEach(function () {
    SeoDeskCovers::removeTree($this->sdWeb);
});

function sdOwner(string $role = 'owner'): AdminUser
{
    $u = AdminUser::create([
        'name' => 'SD '.$role, 'email' => 'sd-'.$role.'-'.uniqid().'@example.com',
        'password' => Hash::make('secret-secret'), 'role' => $role,
    ]);
    test()->actingAs($u, 'admin');

    return $u;
}

function sdProduct(array $over = []): Product
{
    static $n = 0;
    $slug = 'desk-serum-'.uniqid();

    // A counter, not random_int: forty products from a 100k range collided
    // on the unique wc_id about one run in fifty.
    return Product::create($over + [
        'name' => 'Desk Serum '.uniqid(), 'slug' => $slug, 'sku' => 'SD-'.uniqid(), 'wc_id' => 900000 + (++$n),
        'type' => 'simple', 'status' => 'publish', 'is_visible' => true, 'price' => 9900, 'stock_status' => 'instock',
    ]);
}

function sdBody(): string
{
    return '<h2>Why your skin feels tight in Dubai</h2>'.str_repeat('<p>Air conditioning and heat pull water out of the skin all day, so a light layered routine works better than one heavy cream. </p>', 8);
}

function sdArticle(array $over = []): array
{
    // A different format every call: the desk refuses two in a row with the same one.
    static $f = 0;

    return $over + [
        'format' => SeoDesk::FORMATS[$f++ % count(SeoDesk::FORMATS)], 'headline' => 'Korean hydration routine for the UAE heat',
        'cover' => SeoDeskCovers::dataUrl(),
        'type' => 'article', 'title' => 'Korean hydration routine for the UAE heat', 'keyword' => 'hydration routine uae',
        'why' => 'Position 14 for "hydration routine uae" with 900 impressions; page one is thin listicles.',
        'slug' => 'hydration-routine-uae', 'meta_title' => 'Hydration routine for UAE heat', 'meta_description' => 'A light layered routine.',
        'body_html' => sdBody(), 'products' => [], 'faq' => [['q' => 'How often?', 'a' => 'Twice a day.']],
        'sources' => ['https://pubmed.ncbi.nlm.nih.gov/1/'],
    ];
}

/** Drop a researcher's file on the desk, as the owner. */
/** A waiting article card written straight to the table, for tests about the screen rather than the door. */
function sdRow(string $slug, array $payload = []): int
{
    return (int) DB::table('seo_proposals')->insertGetId([
        'type' => 'article', 'status' => 'pending', 'title' => 'Article '.$slug, 'why' => 'Because it is worth it, in plain words.',
        'target_type' => 'post', 'target_url' => url('/blog/'.$slug.'/'), 'payload' => json_encode($payload + ['slug' => $slug, 'products' => []]),
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function sdDrop(array $proposals, string $round = '2026-W51'): \Illuminate\Testing\TestResponse
{
    if (! auth('admin')->check()) {
        sdOwner();
    }

    return test()->postJson('/admin-api/seo-desk/import', ['text' => json_encode(['round' => $round, 'proposals' => $proposals]), 'name' => $round.'.json']);
}

it('is wired up exactly once: the admin routes, the screen and the sidebar row', function () {
    $web = file_get_contents(base_path('routes/web.php'));
    expect(substr_count($web, "require __DIR__.'/seo-desk-admin.php';"))->toBe(1)
        ->and(substr_count(file_get_contents(resource_path('views/admin/app.blade.php')), "@include('admin.partials.seo-desk-screen')"))->toBe(1)
        ->and(substr_count(file_get_contents(app_path('Support/AdminNav.php')), "'id' => 'seodesk'"))->toBe(1);
});

it('opens exactly two doors outside the admin login, and both are shut without the owner\'s key', function () {
    // Claude's door: send a round, read the owner's decisions. Nothing else outside admin-api,
    // and with no key made (or a guessed one) both answer 401 and say nothing more.
    $uris = collect(app('router')->getRoutes()->getRoutes())->map(fn ($r) => $r->uri())
        ->filter(fn ($u) => str_contains($u, 'seo-desk') && ! str_starts_with($u, 'admin-api/'))->sort()->values()->all();
    expect($uris)->toBe(['seo-desk/v1/notes', 'seo-desk/v1/round'])
        ->and(substr_count(file_get_contents(base_path('routes/web.php')), "require __DIR__.'/seo-desk-api.php';"))->toBe(1);

    test()->postJson('/seo-desk/v1/round', ['proposals' => [sdArticle()]])->assertStatus(401)->assertExactJson(['error' => 'Not authorised.']);
    test()->getJson('/seo-desk/v1/notes')->assertStatus(401);
    test()->withToken('kbbseo_'.str_repeat('a', 48))->getJson('/seo-desk/v1/notes')->assertStatus(401);
    test()->getJson('/seo-desk/v1/feed/overview')->assertNotFound();
    expect(DB::table('seo_proposals')->count())->toBe(0);
});

it('lets Claude put a round on the desk with the owner\'s key, which only waits for him', function () {
    sdOwner();
    $live = sdProduct();
    $key = test()->postJson('/admin-api/seo-desk/key')->assertOk()->assertHeader('Cache-Control')->json('key');

    // Only its sha256 is kept: the key itself is shown once and stored nowhere.
    expect($key)->toStartWith('kbbseo_')
        ->and(DB::table('settings')->where('key', SeoDesk::KEY_HASH)->value('value'))->not->toContain($key);
    test()->getJson('/admin-api/seo-desk')->assertJsonPath('claude.connected', true)->assertJsonPath('claude.last_seen', null);

    auth('admin')->logout();
    test()->withToken($key)->postJson('/seo-desk/v1/round', ['round' => '2026-W52', 'proposals' => [sdArticle(['products' => [url($live->url())]])]])
        ->assertOk()->assertJsonCount(1, 'saved')->assertJsonPath('round', '2026-W52');

    expect(DB::table('seo_proposals')->value('status'))->toBe('pending')
        ->and(Post::query()->count())->toBe(0);

    // The same idea again is refused: it is already waiting. And a round sent twice (a retry after a
    // dropped connection) does not hand the owner its report twice -- it did, before this check.
    test()->withToken($key)->postJson('/seo-desk/v1/round', ['proposals' => [sdArticle()]])->assertStatus(422);
    $report = ['type' => 'report', 'title' => 'Where we stand, week 52', 'html' => '<p>Two wins this week.</p>'];
    test()->withToken($key)->postJson('/seo-desk/v1/round', ['proposals' => [$report]])->assertOk()->assertJsonCount(1, 'saved');
    test()->withToken($key)->postJson('/seo-desk/v1/round', ['proposals' => [$report]])->assertStatus(422)
        ->assertJsonPath('refused.0.error', 'This report is already on the desk.');

    sdOwner();
    test()->getJson('/admin-api/seo-desk')->assertJsonPath('claude.connected', true)
        ->assertJsonPath('counts.pending', 2);
    expect(test()->getJson('/admin-api/seo-desk')->json('claude.last_seen'))->toBeInt();
});

it('shows Claude the owner\'s decisions and reasons, and nothing else', function () {
    sdDrop([sdArticle()])->assertOk();
    test()->postJson('/admin-api/seo-desk/'.DB::table('seo_proposals')->value('id').'/reject', ['note' => 'Too salesy'])->assertOk();
    $key = test()->postJson('/admin-api/seo-desk/key')->json('key');
    auth('admin')->logout();

    $notes = test()->withToken($key)->getJson('/seo-desk/v1/notes')->assertOk()->json();
    expect($notes['waiting'])->toBe(0)
        ->and($notes['room'])->toBe(SeoDesk::MAX_PENDING)
        ->and(array_keys($notes['decisions'][0]))->toBe(['type', 'status', 'title', 'keyword', 'url', 'owner_note', 'round', 'sent', 'decided', 'format'])
        ->and($notes['decisions'][0]['status'])->toBe('rejected')
        ->and($notes['decisions'][0]['owner_note'])->toBe('Too salesy');
});

it('kills the old key on "New key" and every key on "Turn off"', function () {
    sdOwner();
    $old = test()->postJson('/admin-api/seo-desk/key')->json('key');
    $new = test()->postJson('/admin-api/seo-desk/key')->json('key');
    test()->withToken($old)->getJson('/seo-desk/v1/notes')->assertStatus(401);
    test()->withToken($new)->getJson('/seo-desk/v1/notes')->assertOk();

    test()->deleteJson('/admin-api/seo-desk/key')->assertOk();
    test()->withToken($new)->getJson('/seo-desk/v1/notes')->assertStatus(401);
    test()->getJson('/admin-api/seo-desk')->assertJsonPath('claude.connected', false);
});

it('queues a dropped article, keeps only live products named by address or id, and changes nothing on the shop', function () {
    $live = sdProduct();
    $gone = sdProduct(['stock_status' => 'outofstock']);
    $hidden = sdProduct(['is_visible' => false]);

    sdDrop([sdArticle(['products' => [url($live->url()), $gone->id, url($hidden->url()), url('/product/no-such-thing/')]])])
        ->assertOk()->assertJsonCount(1, 'saved')->assertJsonPath('round', '2026-W51');

    $row = DB::table('seo_proposals')->first();
    expect($row->status)->toBe('pending')
        ->and($row->batch)->toBe('2026-W51')
        ->and(json_decode($row->payload, true)['products'])->toBe([$live->id])
        ->and(Post::query()->count())->toBe(0);
});

it('says plainly what is wrong with a file that is not the researcher\'s', function () {
    sdOwner();
    test()->postJson('/admin-api/seo-desk/import', ['text' => 'hello', 'name' => 'notes.txt'])->assertStatus(422)
        ->assertJsonPath('refused.0.error', 'That is not a researcher\'s file. Drop the .json file from the weekly SEO round.');
    test()->postJson('/admin-api/seo-desk/import', ['text' => '{"round":"x"}'])->assertStatus(422);
    expect(DB::table('seo_proposals')->count())->toBe(0);
});

it('refuses an article with an outside link, a taken slug, a thin body or no reason, and names each one', function () {
    Post::create(['slug' => 'taken', 'title' => 'Taken', 'body' => '<p>x</p>', 'status' => 'published']);

    $res = sdDrop([
        sdArticle(['body_html' => sdBody().'<p><a href="https://spam.example/x">cheap</a></p>']),
        sdArticle(['slug' => 'taken']),
        sdArticle(['body_html' => '<p>Too short.</p>']),
        sdArticle(['why' => 'trust me']),
        sdArticle(['slug' => 'x', 'body_html' => sdBody().'<p><a href="https://pubmed.ncbi.nlm.nih.gov/2/">study</a></p>']),
    ]);

    expect($res->json('saved'))->toBe([])->and($res->json('refused'))->toHaveCount(5)
        ->and($res->json('refused.0.title'))->toBe('Korean hydration routine for the UAE heat')
        ->and(DB::table('seo_proposals')->count())->toBe(0);

    // A citation it declares is fine; a script link is stripped, never stored.
    sdDrop([sdArticle(['body_html' => sdBody().'<p><a href="https://pubmed.ncbi.nlm.nih.gov/1/">study</a> <a href="javascript:alert(1)">x</a></p>'])])->assertOk();
    expect(DB::table('seo_proposals')->value('payload'))->toContain('pubmed')->not->toContain('javascript');
});

it('never asks again about something the owner rejected, or something already waiting', function () {
    // The defect this catches: the same idea in every weekly file, so "no" means nothing.
    sdDrop([sdArticle()])->assertOk();
    sdDrop([sdArticle()])->assertStatus(422)->assertJsonPath('refused.0.error', 'You already have this article waiting on the desk.');

    test()->postJson('/admin-api/seo-desk/'.DB::table('seo_proposals')->value('id').'/reject', ['note' => 'Too salesy'])->assertOk();
    sdDrop([sdArticle()])->assertStatus(422)->assertJsonPath('refused.0.error', 'You rejected this article before ("Too salesy").');
    expect(DB::table('seo_proposals')->count())->toBe(1);
});

it('caps a file at thirty ideas', function () {
    // Reports, not articles: a round can no longer hold thirty articles (one per format).
    $res = sdDrop(array_map(fn ($i) => ['type' => 'report', 'title' => 'Cap '.$i, 'html' => '<p>x</p>'], range(1, 33)))->assertOk();
    expect($res->json('saved'))->toHaveCount(30)
        ->and(DB::table('seo_proposals')->count())->toBe(30);
});

it('publishes an approved article with its products and FAQ, or keeps it a draft', function () {
    $p = sdProduct();
    sdDrop([sdArticle(['products' => [url($p->url())]]), sdArticle(['slug' => 'second-one'])])->assertOk();
    [$a, $b] = DB::table('seo_proposals')->orderBy('id')->pluck('id')->all();

    test()->postJson('/admin-api/seo-desk/'.$a.'/approve', ['publish' => true])->assertOk();
    test()->postJson('/admin-api/seo-desk/'.$b.'/approve', ['publish' => false])->assertOk();

    $pub = Post::query()->where('slug', 'hydration-routine-uae')->first();
    expect($pub->status)->toBe('published')
        ->and($pub->body)->toContain('[kbb_products ids="'.$p->id.'"')->toContain('How often?')
        ->and($pub->seo['title'])->toBe('Hydration routine for UAE heat')
        ->and(Post::query()->where('slug', 'second-one')->value('status'))->toBe('draft')
        ->and(DB::table('seo_proposals')->where('id', $a)->value('status'))->toBe('applied');

    // A second tap on the same card must not make a second post.
    test()->postJson('/admin-api/seo-desk/'.$a.'/approve', ['publish' => true])->assertStatus(422);
    expect(Post::query()->count())->toBe(2);
});

it('places an approved internal link exactly once, at the sentence it named, on a page that exists', function () {
    $post = Post::create(['slug' => 'acne-guide', 'title' => 'Acne guide', 'status' => 'published',
        'body' => '<p>Start slowly with a gentle BHA toner twice a week.</p><p>Then add more.</p>']);
    $toner = sdProduct(['slug' => 'bha-toner']);
    $link = fn (string $to) => [
        'type' => 'link', 'title' => 'Link the BHA toner', 'why' => 'The toner page sits at position 11 and this guide ranks first.',
        'source_url' => str_replace('://', '://www.', url('/blog/acne-guide/')), 'sentence' => 'Start slowly with a gentle BHA toner twice a week.',
        'anchor' => 'gentle BHA toner', 'url' => $to, 'position' => 'First paragraph',
    ];

    // A link to a page the shop does not have is refused before the owner ever sees it.
    sdDrop([$link('/product/no-such-toner/')])->assertStatus(422);
    sdDrop([$link('/product/bha-toner/')])->assertOk();
    test()->postJson('/admin-api/seo-desk/'.DB::table('seo_proposals')->value('id').'/approve')->assertOk();

    expect($post->fresh()->body)->toBe('<p>Start slowly with a <a href="/product/bha-toner/">gentle BHA toner</a> twice a week.</p><p>Then add more.</p>');
});

it('refuses a link whose sentence is missing, repeated or already linked', function () {
    $desk = app(SeoDesk::class);
    expect(fn () => $desk->linkPlace('<p>One.</p>', 'Two two two two two two two.', 'two'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $desk->linkPlace('<p>Same sentence here, twice.</p><p>Same sentence here, twice.</p>', 'Same sentence here, twice.', 'sentence'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $desk->linkPlace('<p><a href="/x">Already a linked sentence here.</a></p>', 'Already a linked sentence here.', 'linked'))->toThrow(InvalidArgumentException::class);
});

it('marks a link "could not apply", not applied, when the article changed before approval', function () {
    $post = Post::create(['slug' => 'g', 'title' => 'G', 'status' => 'published', 'body' => '<p>Use a gentle cleanser every single evening.</p>']);
    sdProduct(['slug' => 'cleanser-one']);
    sdDrop([[
        'type' => 'link', 'title' => 'Link cleanser', 'why' => 'Cleanser page is on page two for the main query.',
        'source_url' => '/blog/g/', 'sentence' => 'Use a gentle cleanser every single evening.', 'anchor' => 'gentle cleanser', 'url' => '/product/cleanser-one/',
    ]])->assertOk();
    $post->update(['body' => '<p>Rewritten by the owner.</p>']);

    test()->postJson('/admin-api/seo-desk/'.DB::table('seo_proposals')->value('id').'/approve')->assertStatus(422);
    expect(DB::table('seo_proposals')->value('status'))->toBe('failed')
        ->and($post->fresh()->body)->toBe('<p>Rewritten by the owner.</p>');
});

it('finds the page a Google title is for by its address, and the owner\'s edits win', function () {
    $p = sdProduct(['seo' => ['description' => 'old']]);
    sdDrop([[
        'type' => 'meta', 'title' => 'Better title', 'why' => 'Position 4 with a CTR of 0.8 percent on 3,000 impressions.',
        'url' => url('/product/'.$p->slug.'/'), 'meta_title' => 'Agent title', 'meta_description' => 'Agent description',
    ]])->assertOk();
    expect(DB::table('seo_proposals')->first(['target_type', 'target_id']))->toEqual((object) ['target_type' => 'product', 'target_id' => $p->id]);

    test()->postJson('/admin-api/seo-desk/'.DB::table('seo_proposals')->value('id').'/approve', ['meta_title' => 'Owner title'])->assertOk();
    $seo = $p->fresh()->seo;
    expect($seo['title'])->toBe('Owner title')->and($seo['desc'])->toBe('Agent description')->and($seo)->not->toHaveKey('description');
});

it('shows each article\'s products with a picture, in one query however many cards there are', function () {
    $cards = function (int $n) {
        DB::table('seo_proposals')->delete();
        $ids = collect(range(1, $n))->map(fn () => sdProduct(['image' => 'uploads/products/x.webp'])->id)->all();
        sdOwner();
        foreach (range(1, $n) as $i) {
            sdRow('flat-'.$n.'-'.$i, ['products' => $ids]);
        }
        test()->getJson('/admin-api/seo-desk')->assertOk(); // warm, as the dropped file's request used to
        DB::enableQueryLog();
        DB::flushQueryLog();
        $body = test()->getJson('/admin-api/seo-desk')->assertOk()->json();
        $q = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$q, $body];
    };

    [$few, $body] = $cards(3);
    [$many] = $cards(12);
    expect($many)->toBe($few)
        ->and($body['proposals'][0]['payload']['products'][0])->toHaveKeys(['name', 'url', 'thumb', 'live']);
});

it('shows the race for Google with its movement, from what Claude saw, with every field cleaned', function () {
    // The owner: "the main goal is to get ranking asap in google, and ahead of the competitors".
    $row = fn (string $kw, mixed $pos, array $extra = []) => $extra + ['keyword' => $kw, 'url' => '/collections/sunscreen/', 'position' => $pos, 'leaders' => ['kbeautyarabia.com'], 'checked' => '2026-12-14'];
    sdDrop([['type' => 'report', 'title' => 'Week 51', 'html' => '<p>a</p>', 'rankings' => [$row('sunscreen uae', 14), $row('pdrn serum', 9), $row('toner dubai', null)]]], '2026-W51')->assertOk();
    sdDrop([['type' => 'report', 'title' => 'Week 52', 'html' => '<p>b</p>', 'rankings' => [
        $row('Sunscreen UAE', 8),
        $row('pdrn serum', 12),
        $row('toner dubai', 30),
        $row('cica cream', 3),
        // Junk a careless round could carry: an outside page, a made-up position, script and dupes in leaders.
        $row('bad row', 500, ['url' => 'javascript:alert(1)', 'leaders' => ['https://www.Noon.com/ae/x', 'noon.com', '<b>x</b>', 'a', '1.com', '2.com', '3.com', '4.com'], 'checked' => 'soon']),
        ['keyword' => ''],
    ]]], '2026-W52')->assertOk();

    $race = collect(test()->getJson('/admin-api/seo-desk')->assertOk()->json('dashboard.race'))->keyBy('keyword');

    expect($race)->toHaveCount(5)
        ->and($race['Sunscreen UAE']['position'])->toBe(8)->and($race['Sunscreen UAE']['was'])->toBe(14)
        ->and($race['pdrn serum']['was'])->toBe(9)
        ->and($race['toner dubai']['was'])->toBeNull()
        ->and($race['cica cream']['was'])->toBe('new')
        ->and($race['bad row']['url'])->toBe('')
        ->and($race['bad row']['position'])->toBeNull()
        ->and($race['bad row']['leaders'])->toBe(['noon.com', '1.com', '2.com', '3.com', '4.com'])
        ->and($race['bad row']['checked'])->toBe('');
});

it('counts eight weeks of progress in the same queries for 3 ideas as for 40', function () {
    $dash = function (int $n) {
        DB::table('seo_proposals')->delete();
        sdOwner();
        foreach (range(1, $n) as $i) {
            sdRow('wk-'.$n.'-'.$i);
        }
        test()->getJson('/admin-api/seo-desk')->assertOk(); // warm, as the dropped file's request used to
        DB::table('seo_proposals')->update(['status' => 'applied', 'decided_at' => now()]);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $weeks = test()->getJson('/admin-api/seo-desk?status=applied')->assertOk()->json('dashboard.weeks');
        $q = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$q, $weeks];
    };

    [$few, $w3] = $dash(3);
    [$many, $w40] = $dash(30);
    expect($many)->toBe($few)
        ->and($w3)->toHaveCount(8)
        ->and(end($w3)['article'])->toBe(3)->and(end($w3)['sent'])->toBe(3)
        ->and(end($w40)['article'])->toBe(30)
        ->and(end($w40)['week'])->toBe(now()->startOfWeek()->format('Y-m-d'));
});

it('lets only the owner use the desk; guests and staff are refused', function () {
    sdDrop([sdArticle()])->assertOk();
    $id = DB::table('seo_proposals')->value('id');
    auth('admin')->logout();

    test()->getJson('/admin-api/seo-desk')->assertStatus(401);
    foreach (['support', 'editor', 'manager'] as $role) {
        sdOwner($role);
        test()->getJson('/admin-api/seo-desk')->assertForbidden();
        test()->postJson('/admin-api/seo-desk/'.$id.'/approve')->assertForbidden();
        test()->postJson('/admin-api/seo-desk/import', ['text' => '[]'])->assertForbidden();
        test()->postJson('/admin-api/seo-desk/key')->assertForbidden();
        test()->deleteJson('/admin-api/seo-desk/key')->assertForbidden();
    }
    expect(DB::table('settings')->where('key', SeoDesk::KEY_HASH)->value('value'))->toBeNull();

    sdOwner();
    test()->getJson('/admin-api/seo-desk')->assertOk()->assertJsonPath('counts.pending', 1);
    expect(Post::query()->count())->toBe(0);
});

it('takes Claude\'s round even when the shop\'s block list or firewall covers Claude\'s cloud address', function () {
    /*
     * The defect, live on 17 December 2026: the first real round came back
     * 403 {"blocked":true,"reference":"B1"} -- the owner's IP block #1 covers
     * the cloud address Claude's session sends from, and under the default
     * "cart, checkout and forms" scope a blocked address may read but may
     * not POST. GET /notes worked, so the key looked fine; the round never
     * reached the desk. The door is server-to-server and answers only to the
     * owner's key (401 otherwise, throttled), exactly like a gateway webhook,
     * so neither BlockGate nor the firewall looks at it. Drop the
     * 'seo-desk/v1' clause from BlockGate::isServerToServer() and the
     * blocked POST below is 403 again.
     */
    $owner = sdOwner();
    test()->actingAs($owner, 'admin')->withServerVariables(['REMOTE_ADDR' => '94.200.200.200'])
        ->postJson('/admin-api/cart-tracking/blocks', ['target' => '203.0.113.7', 'mode' => 'range', 'reason' => 'Cloud scraper'])
        ->assertOk();
    $key = test()->postJson('/admin-api/seo-desk/key')->assertOk()->json('key');
    auth('admin')->logout();

    $from = fn () => test()->withServerVariables(['REMOTE_ADDR' => '203.0.113.40']);
    $from()->withToken($key)->postJson('/seo-desk/v1/round', ['proposals' => [sdArticle()]])->assertOk()->assertJsonCount(1, 'saved');
    $from()->withToken($key)->getJson('/seo-desk/v1/notes')->assertOk();

    // Still shut without the key, and the rest of the shop is still refused to that address.
    $from()->flushHeaders()->postJson('/seo-desk/v1/round', ['proposals' => [sdArticle(['slug' => 'other'])]])->assertStatus(401);
    $from()->postJson('/api/cart/add', ['product_id' => sdProduct()->id])->assertStatus(403);

    // The firewall skips the same two doors, and only those.
    $routes = collect(app('router')->getRoutes()->getRoutes());
    foreach (['seo-desk/v1/round', 'seo-desk/v1/notes'] as $uri) {
        expect(\App\Services\Security\Firewall::exempt($routes->first(fn ($r) => $r->uri() === $uri)))->toBeTrue();
    }
    expect(\App\Services\Security\Firewall::exempt($routes->first(fn ($r) => $r->uri() === 'api/cart/add')))->toBeFalse();
});
