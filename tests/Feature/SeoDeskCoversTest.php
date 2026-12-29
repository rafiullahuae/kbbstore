<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\Post;
use App\Services\SeoDesk\SeoDesk;
use App\Support\CoverImage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\SeoDeskCovers;

/**
 * Store -> SEO Desk: covers, formats and headlines (29 December 2026).
 *
 * The owner, angry: the desk's new articles reached the shop with no picture,
 * only the generic placeholder -- "don't give anything for approval without
 * images design according to the content". And "all your blogs in same format.
 * i want different formats, different lengths". And, found on live: articles
 * were published titled "New article: ..." because the CARD title the owner
 * reads became the post title.
 */
beforeEach(function () {
    $this->web = SeoDeskCovers::useTempWebRoot();
    $u = AdminUser::create(['name' => 'DC', 'email' => 'dc-'.uniqid().'@example.com', 'password' => Hash::make('secret-secret'), 'role' => 'owner']);
    $this->actingAs($u, 'admin');
});

afterEach(function () {
    SeoDeskCovers::removeTree($this->web);
});

function dcArticle(array $over = []): array
{
    static $n = 0;
    $n++;

    return $over + [
        'type' => 'article', 'title' => 'New article: sunscreen for oily skin '.$n, 'headline' => 'The best Korean sunscreens for oily skin in UAE heat',
        'format' => 'guide', 'cover' => SeoDeskCovers::dataUrl(),
        'why' => 'Position 18 for "sunscreen oily skin uae"; page one is thin listicles.', 'slug' => 'oily-sunscreen-'.$n,
        'body_html' => str_repeat('<p>Heat and humidity make heavy creams pill and slide, so a light gel sunscreen layered thinly works better. </p>', 8),
    ];
}

function dcDrop(array $proposals, string $round = '2026-W53'): \Illuminate\Testing\TestResponse
{
    return test()->postJson('/admin-api/seo-desk/import', ['text' => json_encode(['round' => $round, 'proposals' => $proposals])]);
}

function dcFiles(string $web): array
{
    return glob($web.'/uploads/seo-desk/*') ?: [];
}

it('leaves out an article with no cover, and says what a cover must be', function () {
    // Defect: the desk took articles with no picture and the shop drew the ✨ placeholder.
    // Mutation: drop the coverImage() call in validArticle() and this is saved (200), not refused.
    dcDrop([dcArticle(['cover' => null])])->assertStatus(422)
        ->assertJsonPath('refused.0.error', fn ($e) => str_starts_with($e, 'Every article needs a cover designed for its content: cover = a data URL') && str_contains($e, '1600x800'));

    expect(DB::table('seo_proposals')->count())->toBe(0)->and(dcFiles($this->web))->toBe([]);
});

it('refuses anything that is not a real, big enough, roughly 2:1 PNG, JPEG or WebP', function () {
    // Defect class: a "picture" that is a script (SVG), a lie about its type, a thumbnail, a
    // portrait, a 30 MB upload or a 40-megapixel decompression bomb, stored and served from the shop.
    // Mutation: trust the declared type (skip getimagesizefromstring) and the SVG-as-png case saves.
    $ihdr = function (int $w, int $h): string {
        $data = 'IHDR'.pack('NNCCCCC', $w, $h, 8, 2, 0, 0, 0);

        return "\x89PNG\r\n\x1a\n".pack('N', 13).$data.pack('N', crc32($data));
    };
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="1600" height="800"><script>alert(1)</script></svg>';
    $cases = [
        'svg' => ['data:image/svg+xml;base64,'.base64_encode($svg), 'not a PNG, JPEG or WebP data URL'],
        'svg as png' => ['data:image/png;base64,'.base64_encode($svg), 'not a PNG, JPEG or WebP picture'],
        'text' => ['data:image/png;base64,'.base64_encode(str_repeat('hello ', 50)), 'not a PNG, JPEG or WebP picture'],
        'not base64' => ['data:image/png;base64,***', 'does not decode'],
        'a link' => ['https://kbeautybliss.com/uploads/products/x.webp', 'not a PNG, JPEG or WebP data URL'],
        'tiny' => [SeoDeskCovers::dataUrl(800, 400), '800x400, too small'],
        'square' => [SeoDeskCovers::dataUrl(1600, 1600), '1600x1600, the wrong shape'],
        'too wide' => [SeoDeskCovers::dataUrl(2400, 800), '2400x800, the wrong shape'],
        'oversize' => ['data:image/png;base64,'.base64_encode(random_bytes(2_700_000)), 'larger than 2.5 MB'],
        'bomb header' => ['data:image/png;base64,'.base64_encode($ihdr(9000, 4500)), 'over 25 megapixels'],
    ];

    $i = 0;
    foreach ($cases as $name => [$cover, $says]) {
        $res = dcDrop([dcArticle(['cover' => $cover, 'format' => SeoDesk::FORMATS[$i++ % 8]])])->assertStatus(422);
        expect($res->json('refused.0.error'))->toContain($says);
    }

    // A GIF is a real picture but not one of the three.
    $g = imagecreatetruecolor(1600, 800);
    ob_start();
    imagegif($g);
    dcDrop([dcArticle(['cover' => 'data:image/png;base64,'.base64_encode((string) ob_get_clean())])])->assertStatus(422);

    expect(DB::table('seo_proposals')->count())->toBe(0)->and(dcFiles($this->web))->toBe([]);
});

it('stores a real picture re-encoded as WebP under uploads/seo-desk, and the approved article wears it', function () {
    // Defect: the approved article had no cover. Mutation: drop `$post->cover = $cover` in
    // applyArticle() and the cover expectation is null; drop the re-encode and the tail survives.
    $png = SeoDeskCovers::dataUrl(2000, 1000);
    $withTail = 'data:image/png;base64,'.base64_encode(base64_decode(substr($png, 22)).'<?php echo "pwned"; ?>');
    dcDrop([dcArticle(['cover' => $withTail, 'slug' => 'oily-skin-sunscreen'])])->assertOk()->assertJsonCount(1, 'saved');

    $row = DB::table('seo_proposals')->first();
    $p = json_decode($row->payload, true);
    expect($p['cover'])->toMatch('#^uploads/seo-desk/oily-skin-sunscreen-[0-9a-f]{8}\.webp$#')
        ->and($row->payload)->not->toContain('base64')
        ->and($p['format'])->toBe('guide');

    $file = public_path($p['cover']);
    $info = getimagesize($file);
    expect($info[2])->toBe(IMAGETYPE_WEBP)->and($info[0])->toBe(1600)->and($info[1])->toBe(800)
        ->and(file_get_contents($file))->not->toContain('pwned');

    // The owner SEES it on the card: a URL of the stored file, and nothing of the fingerprint.
    $card = test()->getJson('/admin-api/seo-desk')->assertOk()->json('proposals.0.payload');
    expect($card['cover_url'])->toEndWith('/'.$p['cover'])->and($card)->not->toHaveKey('cover_sha');

    test()->postJson('/admin-api/seo-desk/'.$row->id.'/approve', ['publish' => true])->assertOk();
    $post = Post::query()->where('slug', 'oily-skin-sunscreen')->first();
    expect($post->cover)->toEndWith('/uploads/seo-desk/'.basename($file))
        ->and(CoverImage::src($post->cover))->toBe($post->cover)
        ->and(file_exists($file))->toBeTrue();
});

it('titles the published article with its headline, never the card label', function () {
    // Defect (live): posts were titled "New article: the best Korean sunscreens ..." and
    // "Routine guide: Korean skincare for ...". Mutation: put `$post->title = $p['title']` back in
    // applyArticle() and the first expectation reads "New article: ...".
    dcDrop([dcArticle(['slug' => 'with-headline'])])->assertOk();
    test()->postJson('/admin-api/seo-desk/'.DB::table('seo_proposals')->value('id').'/approve', ['publish' => true])->assertOk();
    expect(Post::query()->where('slug', 'with-headline')->value('title'))->toBe('The best Korean sunscreens for oily skin in UAE heat');

    // A card from before `headline` existed: the label is stripped from the card title.
    foreach (['New article: Sunscreen for oily skin', 'routine guide – Korean skincare for 30s', 'Article: Toner pads', 'ROUTINE: Night barrier care'] as $t) {
        expect(SeoDesk::headlineOf(['title' => $t]))->not->toMatch('/^(new article|article|routine guide|routine)\b/i');
    }
    expect(SeoDesk::headlineOf(['title' => 'Routine guide: Korean skincare for 30s']))->toBe('Korean skincare for 30s')
        ->and(SeoDesk::headlineOf(['title' => 'Routines that work in heat']))->toBe('Routines that work in heat');

    // And it is required (at most 120 characters) on every new article.
    dcDrop([dcArticle(['headline' => '', 'format' => 'checklist'])])->assertStatus(422)->assertJsonPath('refused.0.error', fn ($e) => str_starts_with($e, 'headline is required'));
    dcDrop([dcArticle(['headline' => str_repeat('a', 121), 'format' => 'checklist'])])->assertStatus(422);
});

it('gives an existing article a new cover on approval, and refuses a cover for an article that does not exist', function () {
    // Mutation: drop the post check in validCover() and the missing-article card is saved.
    $post = Post::create(['slug' => 'acne-guide', 'title' => 'Acne guide', 'body' => '<p>x</p>', 'status' => 'published', 'cover' => 'linear-gradient(135deg,#FFF0F4,#FCE0E8)']);
    $cover = fn (string $url) => ['type' => 'cover', 'title' => 'A cover for the acne guide', 'why' => 'It still shows the plain placeholder on the blog.', 'url' => $url, 'cover' => SeoDeskCovers::dataUrl()];

    dcDrop([$cover('/blog/no-such-article/')])->assertStatus(422)->assertJsonPath('refused.0.error', fn ($e) => str_contains($e, 'a cover is for an article that exists'));
    dcDrop([$cover('/blog/acne-guide/')])->assertOk()->assertJsonCount(1, 'saved');
    dcDrop([$cover('/blog/acne-guide/')])->assertStatus(422)->assertJsonPath('refused.0.error', 'You already have a new cover for this article waiting on the desk.');

    $id = DB::table('seo_proposals')->where('type', 'cover')->value('id');
    expect(test()->getJson('/admin-api/seo-desk?status=pending')->json('proposals.0.payload.cover_url'))->toContain('/uploads/seo-desk/acne-guide-');
    expect($post->fresh()->cover)->toStartWith('linear-gradient');

    test()->postJson('/admin-api/seo-desk/'.$id.'/approve')->assertOk();
    expect(CoverImage::src($post->fresh()->cover))->toContain('/uploads/seo-desk/acne-guide-')
        ->and(DB::table('seo_proposals')->where('id', $id)->value('status'))->toBe('applied');
});

it('deletes the cover file when the owner rejects the card', function () {
    // Defect: every rejected poster would stay on the server for good.
    // Mutation: drop the dropCover() call in reject() and the file is still there.
    dcDrop([dcArticle()])->assertOk();
    $files = dcFiles($this->web);
    expect($files)->toHaveCount(1);

    test()->postJson('/admin-api/seo-desk/'.DB::table('seo_proposals')->value('id').'/reject', ['note' => 'Wrong products'])->assertOk();
    expect(file_exists($files[0]))->toBeFalse();
});

it('never takes the same picture twice', function () {
    // The playbook: "never reuse a cover". Mutation: drop the cover_sha lookup and the second saves.
    $same = SeoDeskCovers::dataUrl();
    dcDrop([dcArticle(['cover' => $same])])->assertOk();
    dcDrop([dcArticle(['cover' => $same, 'format' => 'checklist'])])->assertStatus(422)
        ->assertJsonPath('refused.0.error', 'This picture was already sent to the desk. Never reuse a cover: design a new one for this article.');
});

it('needs a format, one per article in a round, and never the format of the last article', function () {
    // Defect: "all your blogs in same format". Mutation: remove either check in articleFormat()
    // and the matching refusal below is saved instead.
    dcDrop([dcArticle(['format' => 'listicle'])])->assertStatus(422)->assertJsonPath('refused.0.error', fn ($e) => str_starts_with($e, 'format is required, one of: guide, routine,'));

    $res = dcDrop([dcArticle(['format' => 'guide']), dcArticle(['format' => 'checklist']), dcArticle(['format' => 'guide'])])->assertOk();
    expect($res->json('saved'))->toHaveCount(2)
        ->and($res->json('refused.0.error'))->toBe('This round already has a "guide" article. Every article in a round needs a different format, so readers get variety.');

    // The last article sent was a checklist (whatever became of it): the next may not be one.
    DB::table('seo_proposals')->where('type', 'article')->update(['status' => 'rejected']);
    dcDrop([dcArticle(['format' => 'checklist'])], '2026-W54')->assertStatus(422)
        ->assertJsonPath('refused.0.error', 'The last article sent to the desk was a "checklist" too. Use a different format (and length) from the previous article.');
    dcDrop([dcArticle(['format' => 'quick-read', 'kind' => 'routine'])], '2026-W54')->assertOk();

    $p = json_decode((string) DB::table('seo_proposals')->orderByDesc('id')->value('payload'), true);
    expect($p['format'])->toBe('quick-read')->and($p['kind'])->toBe('routine');
});

it('takes a round of several megabytes through Claude\'s door', function () {
    // A round with four 2.5 MB covers is ~14 MB of JSON; the old 2 MB cap refused any round with
    // one real cover. Mutation: put MAX_FILE back to 2_000_000 and this is a 422.
    expect(SeoDesk::MAX_FILE)->toBeGreaterThanOrEqual(10_000_000);
    $key = test()->postJson('/admin-api/seo-desk/key')->json('key');
    auth('admin')->logout();

    test()->call('POST', '/seo-desk/v1/round', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$key],
        json_encode(['round' => 'big', 'padding' => str_repeat('x', 5_000_000), 'proposals' => [dcArticle()]]))
        ->assertOk()->assertJsonCount(1, 'saved');
});
