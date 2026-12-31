<?php

declare(strict_types=1);

use App\Models\AdminUser;
use App\Models\Post;
use App\Models\Setting;
use App\Services\SettingsService;
use App\Services\Translation\ArabicInterfaceDrafts;
use App\Services\Translation\InterfaceStrings;
use App\Support\ArticleContents;
use App\Support\Locale;
use Illuminate\Support\Facades\DB;
use Tests\Support\PostEditorRoutes;

/*
 * "In this article" on every article page (Lane TOC). The owner, 29 Dec 2026:
 * "the side sticky panel gone which had the titles links. bring it back for
 * every blog and onwards."
 *
 * WHAT THE DEFECT LOOKED LIKE ON THE SHOP. /blog/<slug>/ printed the title,
 * the cover and the body and nothing else: no list of the article's sections
 * beside it on a computer, none on a phone, and no id on any heading for a link
 * to land on. The old WordPress site had drawn a sticky contents panel beside
 * every post; the Laravel article page never had one. Measured in Chromium
 * (docs/lane-toc-shots/before-*.png): no .kbb-toc on the page at any width.
 *
 * MUTATION NOTES, run in this lane's worktree:
 *   - put store/post.blade.php back (git show HEAD~:...)   -> the first case is red.
 *   - print $kbbToc['html'] even when the panel is off     -> "leaves the body as it was" is red (ids appear).
 *   - drop `position:sticky` from .kbb-toc-d               -> the CSS case is red.
 *   - give the <details> an `open` attribute               -> the first case is red (open by default on a phone).
 *   - read the switch with Setting::query() in the view    -> the query case is red (one more query with the panel).
 *   - drop the capability rows in AdminCapabilities        -> the admin case is red (403 for the owner).
 *   - let saveSettings() store the raw input               -> the 422 assertion is red.
 */

beforeEach(function () {
    PostEditorRoutes::wire($this->app);
});

function tocSet(array $values): void
{
    foreach ($values as $key => $value) {
        Setting::updateOrCreate(['key' => $key], ['value' => (string) $value, 'autoload' => true]);
    }

    Setting::flushMap();
    SettingsService::forgetMemo();
    app(SettingsService::class)->flush();
}

function tocPost(string $slug, int $sections, string $tail = ''): Post
{
    $body = '<p>Intro.</p>';

    for ($i = 1; $i <= $sections; $i++) {
        $body .= '<h2>Section '.$i.'</h2><p>Text '.$i.'.</p>';
    }

    return Post::query()->create([
        'slug' => $slug, 'title' => 'Article '.$slug, 'excerpt' => 'x', 'body' => $body.$tail,
        'tag' => 'Routine', 'author' => 'K-Beauty Bliss', 'status' => 'published', 'published_at' => now()->subDay(),
    ]);
}

function tocOwner(string $role = 'owner'): AdminUser
{
    return AdminUser::create([
        'name' => 'TOC '.$role, 'email' => 'toc-'.$role.'-'.uniqid().'@example.test',
        'password' => 'secret-secret', 'role' => $role,
    ]);
}

it('draws the panel beside the article and a closed box on a phone, each link landing on a heading id', function () {
    tocPost('toc-long', 5, '<h2>Shop the products</h2><p>p</p><h2>Frequently asked questions</h2><h3>Can I skip toner?</h3><p>a</p>');

    $html = (string) $this->get('/blog/toc-long/')->assertOk()->getContent();

    expect(substr_count($html, '<div class="kbb-toc-row">'))->toBe(1)
        ->and(substr_count($html, '<details class="kbb-toc kbb-toc-m"><summary>In this article</summary>'))->toBe(1)
        ->and(substr_count($html, '<aside class="kbb-toc kbb-toc-d" aria-label="In this article">'))->toBe(1);

    preg_match('~<aside class="kbb-toc kbb-toc-d".*?</aside>~s', $html, $aside);
    preg_match_all('~href="#([^"]+)"~', $aside[0], $links);

    expect($links[1])->toBe(['section-1', 'section-2', 'section-3', 'section-4', 'section-5', 'shop-the-products', 'frequently-asked-questions']);

    foreach ($links[1] as $id) {
        expect(substr_count($html, '<h2 id="'.$id.'">'))->toBe(1);
    }
});

it('leaves the body exactly as it was when there are fewer than three headings, or the switch is off', function () {
    $short = tocPost('toc-short', 2);
    $html = (string) $this->get('/blog/toc-short/')->assertOk()->getContent();

    expect($html)->not->toContain('<div class="kbb-toc-row">')->not->toContain('<aside class="kbb-toc')
        ->and($html)->toContain('<div class="abody">'.$short->body.'</div>');

    $long = tocPost('toc-off', 6);
    tocSet([ArticleContents::SETTING => '0']);
    $html = (string) $this->get('/blog/toc-off/')->assertOk()->getContent();

    expect($html)->not->toContain('<div class="kbb-toc-row">')->not->toContain('<details class="kbb-toc')
        ->and($html)->toContain('<div class="abody">'.$long->body.'</div>');
});

it('labels the panel in Arabic on /ar and the migration publishes the same words the classes carry', function () {
    tocSet([Locale::SETTING_ENABLED => '1', Locale::SETTING_RTL => '1']);
    tocPost('toc-ar', 4);

    $html = (string) $this->get('/ar/blog/toc-ar/')->assertOk()->getContent();

    expect($html)->toContain('<aside class="kbb-toc kbb-toc-d" aria-label="في هذه المقالة"><p class="kbb-toc-h">في هذه المقالة</p>')
        ->and($html)->toContain('<summary>في هذه المقالة</summary>');

    $rows = (require database_path('migrations/2028_03_23_100000_journal_contents_panel_arabic.php'))::rows();
    expect($rows['store.journal.contents'][0])->toBe(InterfaceStrings::all()['store']['journal.contents'])
        ->and($rows['store.journal.contents'][1])->toBe(ArabicInterfaceDrafts::all()['store.journal.contents']);
});

it('costs no query: the page asks the same number with the panel on as off, with 3 sections or 40', function () {
    tocPost('toc-q3', 3);
    tocPost('toc-q40', 40);

    $n = 0;
    DB::listen(function () use (&$n) { $n++; });
    $count = function (string $path) use (&$n): int {
        SettingsService::forgetMemo();
        app()->forgetScopedInstances();
        $this->get($path)->assertOk();
        $c = $n;
        $n = 0;

        return $c;
    };

    $count('/blog/toc-q3/'); // warm the file caches once, as a live shop is
    $on3 = $count('/blog/toc-q3/');
    $on40 = $count('/blog/toc-q40/');
    tocSet([ArticleContents::SETTING => '0']);
    $n = 0;
    $count('/blog/toc-q3/');
    $off3 = $count('/blog/toc-q3/');

    expect($on40)->toBe($on3)->and($on3)->toBe($off3);
});

it('is CSS only: sticky beside the column on a computer, no script, headings clear the header', function () {
    $view = (string) file_get_contents(resource_path('views/store/post.blade.php'));

    expect($view)->toContain('.kbb-journal .kbb-toc-d{display:block;grid-column:2;grid-row:1/span 2;position:sticky;top:110px;')
        ->and($view)->toContain('max-height:calc(100vh - 130px);overflow:auto')
        ->and($view)->toContain('@media(min-width:1100px)')
        ->and($view)->toContain('.kbb-journal .abody [id]{scroll-margin-top:110px}')
        ->and($view)->not->toContain('<script')
        ->and($view)->not->toContain('getBoundingClientRect');
});

it('lets the owner turn it off from Content -> Blog Posts, and only his roles can', function () {
    tocPost('toc-admin', 4);

    $this->actingAs(tocOwner(), 'admin');
    $this->getJson('/admin-api/post-editor-settings')->assertOk()->assertExactJson(['contents_panel' => true]);

    $this->postJson('/admin-api/post-editor-settings', ['contents_panel' => 'maybe'])->assertStatus(422);
    $this->postJson('/admin-api/post-editor-settings', ['contents_panel' => false])->assertOk()->assertExactJson(['contents_panel' => false]);
    expect(Setting::query()->where('key', ArticleContents::SETTING)->value('value'))->toBe('0');

    SettingsService::forgetMemo();
    expect((string) $this->get('/blog/toc-admin/')->getContent())->not->toContain('<aside class="kbb-toc');

    $this->postJson('/admin-api/post-editor-settings', ['contents_panel' => true])->assertOk()->assertExactJson(['contents_panel' => true]);

    $this->actingAs(tocOwner('support'), 'admin');
    $this->postJson('/admin-api/post-editor-settings', ['contents_panel' => false])->assertForbidden();
    expect(Setting::query()->where('key', ArticleContents::SETTING)->value('value'))->toBe('1');

    $screen = (string) file_get_contents(resource_path('views/admin/partials/post-editor-screen.blade.php'));
    expect(substr_count($screen, "api('/post-editor-settings')"))->toBe(1);
});

it('prints the scroll highlight with the panel and not without it', function () {
    // Before 30 Dec 2026 nothing lit the section being read. Mutation: drop the
    // `echo $kbbSpy` line from post.blade.php's stylesheet -> red.
    tocPost('toc-long', 6);
    tocPost('toc-short', 2);
    $html = (string) $this->get('/blog/toc-long/')->assertOk()->getContent();
    expect(substr_count($html, '@supports (animation-timeline:view()) and (timeline-scope:--a){.kbb-journal{timeline-scope:'))->toBe(1);

    $short = (string) $this->get('/blog/toc-short/')->assertOk()->getContent();
    expect($short)->not->toContain('timeline-scope:--kt');
});
