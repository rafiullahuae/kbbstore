<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\Post;
use App\Models\Product;
use App\Services\SeoDesk\SeoDesk;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Store -> SEO Desk (17 December 2026).
 *
 * The researcher (the owner's Claude, weekly) reads only the public shop and
 * hands him a file; he drops it on the desk. No key, no secret, no door for a
 * machine ("i don't want to depend on any third party stuff or secrets").
 * NOTHING in the file changes the shop: every article, internal link and Google
 * title waits on the owner's tap.
 */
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
    return $over + [
        'type' => 'article', 'title' => 'Korean hydration routine for the UAE heat', 'keyword' => 'hydration routine uae',
        'why' => 'Position 14 for "hydration routine uae" with 900 impressions; page one is thin listicles.',
        'slug' => 'hydration-routine-uae', 'meta_title' => 'Hydration routine for UAE heat', 'meta_description' => 'A light layered routine.',
        'body_html' => sdBody(), 'products' => [], 'faq' => [['q' => 'How often?', 'a' => 'Twice a day.']],
        'sources' => ['https://pubmed.ncbi.nlm.nih.gov/1/'],
    ];
}

/** Drop a researcher's file on the desk, as the owner. */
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

it('has no door a machine can use: no key, no feed, nothing outside the admin login', function () {
    // The owner asked for no keys and no secrets. A public machine route would need one,
    // so none exists: everything goes through the owner's own admin session.
    $uris = collect(app('router')->getRoutes()->getRoutes())->map(fn ($r) => $r->uri())->filter(fn ($u) => str_contains($u, 'seo-desk'));
    expect($uris->every(fn ($u) => str_starts_with($u, 'admin-api/')))->toBeTrue()
        ->and(test()->getJson('/seo-desk/v1/feed/overview')->status())->toBe(404)
        ->and(test()->postJson('/admin-api/seo-desk/import', ['text' => '[]'])->status())->toBe(401);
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
    $res = sdDrop(array_map(fn ($i) => sdArticle(['slug' => 'cap-'.$i]), range(1, 33)))->assertOk();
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
        sdDrop(array_map(fn ($i) => sdArticle(['slug' => 'flat-'.$n.'-'.$i, 'products' => $ids]), range(1, $n)))->assertOk();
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
    }

    sdOwner();
    test()->getJson('/admin-api/seo-desk')->assertOk()->assertJsonPath('counts.pending', 1);
    expect(Post::query()->count())->toBe(0);
});
