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
 * A research agent (the owner's Claude, on a schedule) reads the shop through
 * /seo-desk/v1/feed/* with a bearer key and queues proposals through
 * /seo-desk/v1/proposals. NOTHING it sends changes the shop: every article,
 * internal link and Google title waits on the owner's Approve.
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

function sdKey(): string
{
    return app(SeoDesk::class)->newToken();
}

function sdProduct(array $over = []): Product
{
    return Product::create($over + [
        'name' => 'Desk Serum '.uniqid(), 'slug' => 'desk-serum-'.uniqid(), 'sku' => 'SD-'.uniqid(), 'wc_id' => random_int(900000, 999999),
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

function sdPropose(string $key, array $proposals): \Illuminate\Testing\TestResponse
{
    return test()->withHeader('Authorization', 'Bearer '.$key)->postJson('/seo-desk/v1/proposals', ['batch' => 't', 'proposals' => $proposals]);
}

it('is wired up exactly once: both route files, the screen and the sidebar row', function () {
    $web = file_get_contents(base_path('routes/web.php'));
    expect(substr_count($web, "require __DIR__.'/seo-desk-api.php';"))->toBe(1)
        ->and(substr_count($web, "require __DIR__.'/seo-desk-admin.php';"))->toBe(1)
        ->and(substr_count(file_get_contents(resource_path('views/admin/app.blade.php')), "@include('admin.partials.seo-desk-screen')"))->toBe(1)
        ->and(substr_count(file_get_contents(app_path('Support/AdminNav.php')), "'id' => 'seodesk'"))->toBe(1);
});

it('fails closed: no key, a wrong key and a revoked key are all refused', function () {
    // The defect this catches: a machine route that answers when no key was ever made (hash empty === hash empty).
    test()->getJson('/seo-desk/v1/feed/overview')->assertStatus(401);
    test()->withHeader('Authorization', 'Bearer ')->getJson('/seo-desk/v1/feed/overview')->assertStatus(401);

    $key = sdKey();
    test()->withHeader('Authorization', 'Bearer '.$key.'x')->getJson('/seo-desk/v1/feed/overview')->assertStatus(401);
    test()->withHeader('Authorization', 'Bearer '.$key)->getJson('/seo-desk/v1/feed/overview')->assertOk();

    app(SeoDesk::class)->revokeToken();
    test()->withHeader('Authorization', 'Bearer '.$key)->getJson('/seo-desk/v1/feed/overview')->assertStatus(401);
    sdPropose($key, [sdArticle()])->assertStatus(401);
    expect(DB::table('seo_proposals')->count())->toBe(0);
});

it('stores only a hash of the key, never the key', function () {
    $key = sdKey();
    expect(DB::table('settings')->where('value', 'like', '%'.$key.'%')->count())->toBe(0);
});

it('hands the agent an allowlist of product fields: no sku, wc_id, price or sales', function () {
    sdProduct();
    $body = test()->withHeader('Authorization', 'Bearer '.sdKey())->getJson('/seo-desk/v1/feed/products')->assertOk()->json();
    $row = $body['products'][0];

    expect(array_keys($row))->toEqualCanonicalizing(['id', 'name', 'brand', 'url', 'in_stock', 'categories', 'about'])
        ->and(json_encode($body))->not->toContain('"wc_id"')->not->toContain('SD-');
});

it('queues a valid article and changes nothing on the shop', function () {
    $live = sdProduct();
    $gone = sdProduct(['stock_status' => 'outofstock']);
    $hidden = sdProduct(['is_visible' => false]);

    sdPropose(sdKey(), [sdArticle(['products' => [$live->id, $gone->id, $hidden->id, 999999]])])
        ->assertOk()->assertJsonCount(1, 'saved');

    $row = DB::table('seo_proposals')->first();
    expect($row->status)->toBe('pending')
        ->and(json_decode($row->payload, true)['products'])->toBe([$live->id])
        ->and(Post::query()->count())->toBe(0);
});

it('refuses an article with an outside link, a taken slug, a thin body or no reason', function () {
    Post::create(['slug' => 'taken', 'title' => 'Taken', 'body' => '<p>x</p>', 'status' => 'published']);
    $key = sdKey();

    $res = sdPropose($key, [
        sdArticle(['body_html' => sdBody().'<p><a href="https://spam.example/x">cheap</a></p>']),
        sdArticle(['slug' => 'taken']),
        sdArticle(['body_html' => '<p>Too short.</p>']),
        sdArticle(['why' => 'trust me']),
        sdArticle(['slug' => 'x', 'body_html' => sdBody().'<p><a href="https://pubmed.ncbi.nlm.nih.gov/2/">study</a></p>']),
    ]);

    expect($res->json('saved'))->toBe([])->and($res->json('refused'))->toHaveCount(5)
        ->and(DB::table('seo_proposals')->count())->toBe(0);

    // A citation it declares is fine; a script link is stripped, never stored.
    sdPropose($key, [sdArticle(['body_html' => sdBody().'<p><a href="https://pubmed.ncbi.nlm.nih.gov/1/">study</a> <a href="javascript:alert(1)">x</a></p>'])])->assertOk();
    expect(DB::table('seo_proposals')->value('payload'))->toContain('pubmed')->not->toContain('javascript');
});

it('caps a call at twenty proposals', function () {
    $res = sdPropose(sdKey(), array_map(fn ($i) => sdArticle(['slug' => 'cap-'.$i]), range(1, 22)))->assertOk();
    expect($res->json('saved'))->toHaveCount(20)
        ->and(DB::table('seo_proposals')->count())->toBe(20);
});

it('publishes an approved article with its products and FAQ, or keeps it a draft', function () {
    $p = sdProduct();
    sdPropose(sdKey(), [sdArticle(['products' => [$p->id]]), sdArticle(['slug' => 'second-one'])])->assertOk();
    [$a, $b] = DB::table('seo_proposals')->orderBy('id')->pluck('id')->all();
    sdOwner();

    test()->postJson('/admin-api/seo-desk/'.$a.'/approve', ['publish' => true])->assertOk();
    test()->postJson('/admin-api/seo-desk/'.$b.'/approve', ['publish' => false])->assertOk();

    $pub = Post::query()->where('slug', 'hydration-routine-uae')->first();
    expect($pub->status)->toBe('published')
        ->and($pub->body)->toContain('[kbb_products ids="'.$p->id.'"')->toContain('How often?')
        ->and($pub->seo['title'])->toBe('Hydration routine for UAE heat')
        ->and(Post::query()->where('slug', 'second-one')->value('status'))->toBe('draft')
        ->and(DB::table('seo_proposals')->where('id', $a)->value('status'))->toBe('applied');

    // A second click on the same card must not make a second post.
    test()->postJson('/admin-api/seo-desk/'.$a.'/approve', ['publish' => true])->assertStatus(422);
    expect(Post::query()->count())->toBe(2);
});

it('places an approved internal link exactly once, at the sentence it named', function () {
    $post = Post::create(['slug' => 'acne-guide', 'title' => 'Acne guide', 'status' => 'published',
        'body' => '<p>Start slowly with a gentle BHA toner twice a week.</p><p>Then add more.</p>']);
    $key = sdKey();

    sdPropose($key, [[
        'type' => 'link', 'title' => 'Link the BHA toner', 'why' => 'The toner page sits at position 11 and this guide ranks first.',
        'source_id' => $post->id, 'sentence' => 'Start slowly with a gentle BHA toner twice a week.',
        'anchor' => 'gentle BHA toner', 'url' => '/product/bha-toner/', 'position' => 'First paragraph',
    ]])->assertOk();
    sdOwner();
    test()->postJson('/admin-api/seo-desk/'.DB::table('seo_proposals')->value('id').'/approve')->assertOk();

    expect($post->fresh()->body)->toBe('<p>Start slowly with a <a href="/product/bha-toner/">gentle BHA toner</a> twice a week.</p><p>Then add more.</p>');
});

it('refuses a link whose sentence is missing, repeated or already linked', function () {
    $desk = app(SeoDesk::class);
    expect(fn () => $desk->linkPlace('<p>One.</p>', 'Two two two two two two two.', 'two'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $desk->linkPlace('<p>Same sentence here, twice.</p><p>Same sentence here, twice.</p>', 'Same sentence here, twice.', 'sentence'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $desk->linkPlace('<p><a href="/x">Already a linked sentence here.</a></p>', 'Already a linked sentence here.', 'linked'))->toThrow(InvalidArgumentException::class);
});

it('marks a link failed, not applied, when the article changed before approval', function () {
    $post = Post::create(['slug' => 'g', 'title' => 'G', 'status' => 'published', 'body' => '<p>Use a gentle cleanser every single evening.</p>']);
    sdPropose(sdKey(), [[
        'type' => 'link', 'title' => 'Link cleanser', 'why' => 'Cleanser category is on page two for the main query.',
        'source_id' => $post->id, 'sentence' => 'Use a gentle cleanser every single evening.', 'anchor' => 'gentle cleanser', 'url' => '/c/cleansers/',
    ]])->assertOk();
    $post->update(['body' => '<p>Rewritten by the owner.</p>']);
    sdOwner();

    test()->postJson('/admin-api/seo-desk/'.DB::table('seo_proposals')->value('id').'/approve')->assertStatus(422);
    expect(DB::table('seo_proposals')->value('status'))->toBe('failed')
        ->and($post->fresh()->body)->toBe('<p>Rewritten by the owner.</p>');
});

it('writes an approved Google title, with the owner\'s edits winning', function () {
    $p = sdProduct(['seo' => ['description' => 'old']]);
    sdPropose(sdKey(), [[
        'type' => 'meta', 'title' => 'Better title', 'why' => 'Position 4 with a CTR of 0.8 percent on 3,000 impressions.',
        'target_type' => 'product', 'target_id' => $p->id, 'meta_title' => 'Agent title', 'meta_description' => 'Agent description',
    ]])->assertOk();
    sdOwner();

    test()->postJson('/admin-api/seo-desk/'.DB::table('seo_proposals')->value('id').'/approve', ['meta_title' => 'Owner title'])->assertOk();
    $seo = $p->fresh()->seo;
    expect($seo['title'])->toBe('Owner title')->and($seo['desc'])->toBe('Agent description')->and($seo)->not->toHaveKey('description');
});

it('keeps the owner\'s reason on a rejection and shows it to the agent', function () {
    $key = sdKey();
    sdPropose($key, [sdArticle()])->assertOk();
    sdOwner();
    test()->postJson('/admin-api/seo-desk/'.DB::table('seo_proposals')->value('id').'/reject', ['note' => 'Too salesy'])->assertOk();

    $feed = test()->withHeader('Authorization', 'Bearer '.$key)->getJson('/seo-desk/v1/feed/proposals')->assertOk()->json('proposals');
    expect($feed[0]['status'])->toBe('rejected')->and(json_encode($feed))->toContain('Too salesy')
        ->and(Post::query()->count())->toBe(0);
});

it('lets only the owner approve, reject or make keys; guests and staff are refused', function () {
    sdPropose(sdKey(), [sdArticle()])->assertOk();
    $id = DB::table('seo_proposals')->value('id');

    test()->getJson('/admin-api/seo-desk')->assertStatus(401);
    foreach (['support', 'editor', 'manager'] as $role) {
        sdOwner($role);
        test()->getJson('/admin-api/seo-desk')->assertForbidden();
        test()->postJson('/admin-api/seo-desk/'.$id.'/approve')->assertForbidden();
        test()->postJson('/admin-api/seo-desk/key')->assertForbidden();
    }

    sdOwner();
    test()->getJson('/admin-api/seo-desk')->assertOk()->assertJsonPath('counts.pending', 1);
    expect(test()->postJson('/admin-api/seo-desk/key')->assertOk()->json('key'))->toStartWith('kbbseo_');
    expect(Post::query()->count())->toBe(0);
});
