<?php

declare(strict_types=1);

namespace App\Services\SeoDesk;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Post;
use App\Models\Product;
use App\Services\Seo\Keywords\SearchConsoleSource;
use App\Services\SettingsService;
use App\Support\RichText;
use App\Support\RoutineConcerns;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Store -> SEO Desk (17 Dec 2026).
 *
 * The owner's brief: research where the shop is losing in Google, find the
 * low-competition searches, write the articles and routine guides, plan the
 * internal links -- and "everything must come to me for approval with proper
 * directions, positions, pages links".
 *
 * So the research agent (a scheduled Claude session on the owner's own plan,
 * following docs/SEO-DESK-PLAYBOOK.md) only ever PROPOSES. It reads the shop
 * through feed() and sends proposals through ingest(); each is stored as a
 * row in seo_proposals and nothing on the shop changes until the owner presses
 * Approve on the SEO Desk screen, which calls apply().
 *
 * Safety, because the agent's words end up on the shop:
 *  - the agent authenticates with a key the owner creates; only its SHA-256 is
 *    stored, it is compared with hash_equals, and no key means every call is
 *    refused (fails closed);
 *  - article HTML passes RichText::clean() on the way in AND again on approve;
 *  - every link must point at this shop (a path, or this host) and every
 *    product must exist and be on sale, checked when the proposal arrives and
 *    again when it is approved, since the shop may have changed in between;
 *  - an internal link is applied only when its exact sentence is still in the
 *    article once, with the anchor inside it once and not already a link.
 */
final class SeoDesk
{
    public const TOKEN_HASH = 'seo_desk_token_hash';

    public const SEEN = 'seo_desk_agent_seen';

    public const TYPES = ['article', 'link', 'meta', 'report'];

    public const MAX_PER_CALL = 20;

    public const MAX_PENDING = 120;

    private const PAGE = 250;

    public function __construct(private SettingsService $settings) {}

    /* ───────────────────────────── the key ───────────────────────────── */

    /** A new key; the old one stops working at once. Returned ONCE, never stored. */
    public function newToken(): string
    {
        $token = 'kbbseo_'.Str::random(40);
        $this->settings->set(self::TOKEN_HASH, hash('sha256', $token));

        return $token;
    }

    public function revokeToken(): void
    {
        $this->settings->set(self::TOKEN_HASH, '');
    }

    public function hasToken(): bool
    {
        return strlen((string) $this->settings->get(self::TOKEN_HASH, '')) === 64;
    }

    public function checkToken(?string $given): bool
    {
        $hash = (string) $this->settings->get(self::TOKEN_HASH, '');

        if (strlen($hash) !== 64 || ! is_string($given) || $given === '') {
            return false;
        }

        $ok = hash_equals($hash, hash('sha256', $given));

        if ($ok) {
            Cache::put(self::SEEN, now()->getTimestamp(), now()->addDays(90));
        }

        return $ok;
    }

    public function lastSeen(): ?int
    {
        $t = Cache::get(self::SEEN);

        return is_int($t) ? $t : null;
    }

    /* ───────────────────────────── the feed ──────────────────────────── */

    /**
     * What the agent reads, one part at a time so no answer grows with the
     * catalogue past a page. Every field is listed: nothing from a model is
     * returned whole (no sku, no wc_id, no sales counts, no customer data).
     *
     * @return array<string, mixed>
     */
    public function feed(string $part, int $page = 1): array
    {
        $page = max(1, $page);

        return match ($part) {
            'overview' => $this->overview(),
            'products' => $this->products($page),
            'posts' => $this->posts(),
            'pages' => $this->pages(),
            'gsc' => $this->gsc(),
            'proposals' => $this->recent(),
            default => ['error' => 'Unknown part. Use overview, products, posts, pages, gsc or proposals.'],
        };
    }

    private function overview(): array
    {
        $concerns = [];

        foreach (RoutineConcerns::LIST as $slug => $label) {
            $concerns[] = ['slug' => $slug, 'label' => $label, 'url' => url('/concern/'.$slug.'/')];
        }

        return [
            'shop' => 'K-Beauty Bliss',
            'site' => rtrim(url('/'), '/'),
            'market' => 'United Arab Emirates (English, with Arabic pages under /ar/)',
            'products' => Product::query()->visible()->count(),
            'product_pages' => (int) ceil(Product::query()->visible()->count() / self::PAGE),
            'posts' => Post::query()->count(),
            'concerns' => $concerns,
            'routines_url' => url('/routines/'),
            'search_console' => (new SearchConsoleSource)->configured(),
            'pending' => DB::table('seo_proposals')->where('status', 'pending')->count(),
            'max_pending' => self::MAX_PENDING,
            'max_per_call' => self::MAX_PER_CALL,
            'playbook' => 'docs/SEO-DESK-PLAYBOOK.md in the repository',
        ];
    }

    private function products(int $page): array
    {
        $rows = Product::query()->visible()
            ->with(['brand:id,name,slug', 'categories:id,name,slug,path,parent_id'])
            ->orderBy('id')
            ->forPage($page, self::PAGE)
            ->get(['id', 'name', 'slug', 'brand_id', 'stock_status', 'short_description', 'description']);

        return [
            'page' => $page,
            'products' => $rows->map(fn (Product $p) => [
                'id' => (int) $p->id,
                'name' => (string) $p->name,
                'brand' => (string) ($p->brand?->name ?? ''),
                'url' => url($p->url()),
                'in_stock' => $p->stock_status !== 'outofstock',
                'categories' => $p->categories->pluck('name')->values()->all(),
                'about' => Str::limit(RichText::toText((string) ($p->short_description ?: $p->description)), 320),
            ])->values()->all(),
        ];
    }

    private function posts(): array
    {
        return ['posts' => Post::query()->orderByDesc('published_at')->orderByDesc('id')->limit(300)
            ->get(['id', 'slug', 'title', 'excerpt', 'body', 'status', 'tag', 'seo', 'published_at'])
            ->map(fn (Post $p) => [
                'id' => (int) $p->id,
                'url' => url(\App\Support\Url::to(\App\Support\UrlScheme::article((string) $p->slug))),
                'title' => (string) $p->title,
                'status' => (string) $p->status,
                'tag' => (string) ($p->tag ?? ''),
                'meta_title' => (string) ($p->seo['title'] ?? ''),
                'meta_description' => (string) ($p->seo['desc'] ?? ''),
                'published_at' => $p->published_at?->toDateString(),
                'body' => (string) $p->body,
            ])->values()->all()];
    }

    private function pages(): array
    {
        $seo = static fn ($bag, string $k): string => (string) (\App\Support\ProductSeo::normalise(is_array($bag) ? $bag : null)[$k] ?? '');

        return [
            'categories' => Category::query()->orderBy('id')->get(['id', 'name', 'slug', 'path', 'parent_id', 'description', 'seo'])
                ->map(fn (Category $c) => [
                    'id' => (int) $c->id, 'name' => (string) $c->name, 'url' => url($c->url()),
                    'meta_title' => $seo($c->seo, 'title'), 'meta_description' => $seo($c->seo, 'desc'),
                    'about' => Str::limit(RichText::toText((string) $c->description), 300),
                ])->values()->all(),
            'brands' => Brand::query()->orderBy('id')->get(['id', 'name', 'slug', 'seo'])
                ->map(fn (Brand $b) => [
                    'id' => (int) $b->id, 'name' => (string) $b->name, 'url' => url($b->url()),
                    'meta_title' => $seo($b->seo, 'title'), 'meta_description' => $seo($b->seo, 'desc'),
                ])->values()->all(),
        ];
    }

    private function gsc(): array
    {
        $src = new SearchConsoleSource;

        if (! $src->configured()) {
            return ['connected' => false, 'note' => 'Search Console is not connected (Store -> SEO Keywords -> Sources). Research from public search results instead.'];
        }

        $rows = $src->rows(90);

        return ['connected' => true, 'error' => $src->error, 'days' => 90, 'rows' => $rows];
    }

    private function recent(): array
    {
        return ['proposals' => DB::table('seo_proposals')->orderByDesc('id')->limit(300)
            ->get(['id', 'type', 'status', 'title', 'keyword', 'target_url', 'note', 'created_at'])
            ->map(fn ($r) => (array) $r)->all()];
    }

    /* ──────────────────────────── the intake ─────────────────────────── */

    /**
     * Proposals from the agent. Each is checked on its own: a bad one is
     * refused with its reason and the good ones are kept.
     *
     * @return array{saved: list<int>, refused: list<array{index: int, error: string}>}
     */
    public function ingest(mixed $list, string $batch = ''): array
    {
        $saved = [];
        $refused = [];

        if (! is_array($list) || ! array_is_list($list)) {
            return ['saved' => [], 'refused' => [['index' => -1, 'error' => 'Send {"proposals": [...]}.']]];
        }

        $pending = DB::table('seo_proposals')->where('status', 'pending')->count();

        foreach (array_slice($list, 0, self::MAX_PER_CALL) as $i => $raw) {
            if ($pending >= self::MAX_PENDING) {
                $refused[] = ['index' => $i, 'error' => 'The owner already has '.self::MAX_PENDING.' proposals waiting. Wait for decisions.'];

                continue;
            }

            try {
                $row = $this->validate(is_array($raw) ? $raw : []);
            } catch (\InvalidArgumentException $e) {
                $refused[] = ['index' => $i, 'error' => $e->getMessage()];

                continue;
            }

            $now = now();
            $saved[] = (int) DB::table('seo_proposals')->insertGetId($row + [
                'status' => 'pending',
                'batch' => mb_substr($batch, 0, 40) ?: null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $pending++;
        }

        if (count($list) > self::MAX_PER_CALL) {
            $refused[] = ['index' => self::MAX_PER_CALL, 'error' => 'Only '.self::MAX_PER_CALL.' proposals per call; the rest were not read.'];
        }

        return ['saved' => $saved, 'refused' => $refused];
    }

    /** @return array<string, mixed> the row to insert */
    public function validate(array $in): array
    {
        $type = (string) ($in['type'] ?? '');

        if (! in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException('type must be one of '.implode(', ', self::TYPES).'.');
        }

        $why = self::text($in['why'] ?? '', 2000);

        if ($type !== 'report' && mb_strlen($why) < 20) {
            throw new \InvalidArgumentException('why is required: the evidence and the reason, in plain words.');
        }

        $base = [
            'type' => $type,
            'title' => self::need(self::text($in['title'] ?? '', 200), 'title'),
            'why' => $why,
            'keyword' => self::text($in['keyword'] ?? '', 160) ?: null,
        ];

        return $base + match ($type) {
            'article' => $this->validArticle($in),
            'link' => $this->validLink($in),
            'meta' => $this->validMeta($in),
            'report' => ['payload' => json_encode(['html' => self::need(RichText::clean((string) ($in['html'] ?? '')), 'html')], JSON_UNESCAPED_UNICODE)],
        };
    }

    private function validArticle(array $in): array
    {
        $title = self::need(self::text($in['title'] ?? '', 200), 'title');
        $slug = Str::slug(self::text($in['slug'] ?? $title, 120));

        if ($slug === '') {
            throw new \InvalidArgumentException('slug is empty.');
        }

        if (Post::query()->where('slug', $slug)->exists()) {
            throw new \InvalidArgumentException('An article already uses the address /blog/'.$slug.'/. Propose links into it or a different angle.');
        }

        $body = RichText::clean((string) ($in['body_html'] ?? ''));

        if (mb_strlen(RichText::toText($body)) < 600) {
            throw new \InvalidArgumentException('body_html is too short to be a useful article (600 characters of text at least).');
        }

        $sources = array_values(array_unique(array_filter(array_map(fn ($s) => self::httpUrl($s), array_slice(is_array($in['sources'] ?? null) ? $in['sources'] : [], 0, 12)))));
        $this->checkLinks($body, $sources);

        $products = $this->liveProducts($in['products'] ?? []);
        $faq = [];

        foreach (array_slice(is_array($in['faq'] ?? null) ? $in['faq'] : [], 0, 8) as $f) {
            $q = self::text($f['q'] ?? '', 200);
            $a = self::text($f['a'] ?? '', 800);

            if ($q !== '' && $a !== '') {
                $faq[] = ['q' => $q, 'a' => $a];
            }
        }

        $links = [];

        foreach (array_slice(is_array($in['links_in'] ?? null) ? $in['links_in'] : [], 0, 10) as $l) {
            $links[] = ['from' => self::text($l['from_url'] ?? '', 500), 'anchor' => self::text($l['anchor'] ?? '', 120)];
        }

        return [
            'target_type' => 'post',
            'target_url' => url(\App\Support\Url::to(\App\Support\UrlScheme::article($slug))),
            'payload' => json_encode([
                'slug' => $slug,
                'title' => $title,
                'kind' => in_array($in['kind'] ?? '', ['article', 'routine'], true) ? $in['kind'] : 'article',
                'concern' => array_key_exists((string) ($in['concern'] ?? ''), RoutineConcerns::LIST) ? (string) $in['concern'] : null,
                'excerpt' => self::text($in['excerpt'] ?? '', 300),
                'meta_title' => self::text($in['meta_title'] ?? '', 70),
                'meta_description' => self::text($in['meta_description'] ?? '', 170),
                'tag' => self::text($in['tag'] ?? '', 40),
                'body' => $body,
                'products' => $products,
                'faq' => $faq,
                'links_in' => $links,
                'sources' => $sources,
            ], JSON_UNESCAPED_UNICODE),
        ];
    }

    private function validLink(array $in): array
    {
        $post = Post::query()->find((int) ($in['source_id'] ?? 0));

        if (! $post) {
            throw new \InvalidArgumentException('source_id must be an existing article id (internal links are added to articles).');
        }

        $sentence = self::text($in['sentence'] ?? '', 600);
        $anchor = self::text($in['anchor'] ?? '', 120);
        $url = self::need($this->internal((string) ($in['url'] ?? '')), 'url (a page on this shop)');

        $this->linkPlace((string) $post->body, $sentence, $anchor);

        return [
            'target_type' => 'post',
            'target_id' => (int) $post->id,
            'target_url' => url(\App\Support\Url::to(\App\Support\UrlScheme::article((string) $post->slug))),
            'payload' => json_encode(['sentence' => $sentence, 'anchor' => $anchor, 'url' => $url, 'position' => self::text($in['position'] ?? '', 200)], JSON_UNESCAPED_UNICODE),
        ];
    }

    private function validMeta(array $in): array
    {
        $kind = (string) ($in['target_type'] ?? '');
        $model = $this->metaModel($kind, (int) ($in['target_id'] ?? 0));

        if (! $model) {
            throw new \InvalidArgumentException('target_type must be post, product, category or brand, with an existing target_id.');
        }

        $title = self::text($in['meta_title'] ?? '', 70);
        $desc = self::text($in['meta_description'] ?? '', 170);

        if ($title === '' && $desc === '') {
            throw new \InvalidArgumentException('Give meta_title, meta_description or both.');
        }

        $current = \App\Support\ProductSeo::normalise(is_array($model->seo) ? $model->seo : null) ?? [];

        return [
            'target_type' => $kind,
            'target_id' => (int) $model->id,
            'target_url' => url($kind === 'post' ? \App\Support\Url::to(\App\Support\UrlScheme::article((string) $model->slug)) : $model->url()),
            'payload' => json_encode([
                'meta_title' => $title, 'meta_description' => $desc,
                'current_title' => (string) ($current['title'] ?? ''), 'current_description' => (string) ($current['desc'] ?? ''),
            ], JSON_UNESCAPED_UNICODE),
        ];
    }

    /* ──────────────────────────── the decision ───────────────────────── */

    /**
     * The owner approved. Returns what happened, in words for the screen.
     *
     * @param  array<string, mixed>  $opts  publish (article), meta_title / meta_description (meta, edited)
     * @return array{ok: bool, message: string}
     */
    public function apply(int $id, array $opts, ?int $by): array
    {
        $row = DB::table('seo_proposals')->where('id', $id)->first();

        if (! $row || $row->status !== 'pending') {
            return ['ok' => false, 'message' => 'This proposal has already been decided.'];
        }

        $p = json_decode((string) $row->payload, true) ?: [];

        try {
            $message = match ($row->type) {
                'article' => $this->applyArticle($p, (bool) ($opts['publish'] ?? false)),
                'link' => $this->applyLink((int) $row->target_id, $p),
                'meta' => $this->applyMeta((string) $row->target_type, (int) $row->target_id, $p, $opts),
                'report' => 'Marked as read.',
            };
        } catch (\InvalidArgumentException $e) {
            $this->decide($id, 'failed', $e->getMessage(), $by, null);

            return ['ok' => false, 'message' => $e->getMessage()];
        }

        $this->decide($id, $row->type === 'report' ? 'read' : 'applied', $message, $by, null);

        return ['ok' => true, 'message' => $message];
    }

    public function reject(int $id, string $note, ?int $by): bool
    {
        $row = DB::table('seo_proposals')->where('id', $id)->first();

        if (! $row || $row->status !== 'pending') {
            return false;
        }

        $this->decide($id, 'rejected', null, $by, self::text($note, 1000));

        return true;
    }

    private function decide(int $id, string $status, ?string $result, ?int $by, ?string $note): void
    {
        DB::table('seo_proposals')->where('id', $id)->update(array_filter([
            'status' => $status,
            'result' => $result,
            'note' => $note,
            'decided_by' => $by,
            'decided_at' => now(),
            'updated_at' => now(),
        ], fn ($v) => $v !== null));
    }

    private function applyArticle(array $p, bool $publish): string
    {
        $slug = (string) ($p['slug'] ?? '');

        if ($slug === '' || Post::query()->where('slug', $slug)->exists()) {
            throw new \InvalidArgumentException('An article already uses /blog/'.$slug.'/.');
        }

        $body = RichText::clean((string) ($p['body'] ?? ''));
        $this->checkLinks($body, (array) ($p['sources'] ?? []));
        $products = $this->liveProducts($p['products'] ?? []);

        if ($products !== []) {
            $body .= "\n<h2>Shop the products</h2>\n".'[kbb_products ids="'.implode(',', $products).'" columns="4" limit="'.count($products).'"]';
        }

        if (($p['faq'] ?? []) !== []) {
            $body .= "\n<h2>Frequently asked questions</h2>";

            foreach ($p['faq'] as $f) {
                $body .= "\n<h3>".e((string) $f['q']).'</h3><p>'.e((string) $f['a']).'</p>';
            }
        }

        $seo = array_filter(['title' => (string) ($p['meta_title'] ?? ''), 'desc' => (string) ($p['meta_description'] ?? '')], fn ($v) => $v !== '');

        $post = new Post;
        $post->slug = $slug;
        $post->title = (string) ($p['title'] ?? '') ?: Str::headline($slug);
        $post->excerpt = (string) ($p['excerpt'] ?? '') ?: null;
        $post->body = $body;
        $post->tag = (string) ($p['tag'] ?? '') ?: null;
        $post->author = 'K-Beauty Bliss';
        $post->status = $publish ? 'published' : 'draft';
        $post->published_at = $publish ? now() : null;
        $post->seo = $seo === [] ? null : $seo;
        $post->save();

        return ($publish ? 'Published at ' : 'Saved as a draft at ').'/blog/'.$slug.'/ (Content -> Articles to edit).';
    }

    private function applyLink(int $postId, array $p): string
    {
        $post = Post::query()->find($postId);

        if (! $post) {
            throw new \InvalidArgumentException('The article no longer exists.');
        }

        $url = $this->internal((string) ($p['url'] ?? ''));

        if ($url === '') {
            throw new \InvalidArgumentException('The link no longer points at this shop.');
        }

        [$start, $len] = $this->linkPlace((string) $post->body, (string) $p['sentence'], (string) $p['anchor']);
        $body = (string) $post->body;
        $post->body = substr($body, 0, $start).'<a href="'.e($url).'">'.substr($body, $start, $len).'</a>'.substr($body, $start + $len);
        $post->save();

        return 'Linked "'.$p['anchor'].'" to '.$url.' in "'.$post->title.'".';
    }

    private function applyMeta(string $kind, int $id, array $p, array $opts): string
    {
        $model = $this->metaModel($kind, $id);

        if (! $model) {
            throw new \InvalidArgumentException('That page no longer exists.');
        }

        $title = self::text($opts['meta_title'] ?? $p['meta_title'] ?? '', 70);
        $desc = self::text($opts['meta_description'] ?? $p['meta_description'] ?? '', 170);
        $seo = is_array($model->seo) ? $model->seo : [];
        unset($seo['description'], $seo['meta_description']);

        if ($title !== '') {
            $seo['title'] = $title;
        }

        if ($desc !== '') {
            $seo['desc'] = $desc;
        }

        $model->seo = $seo;
        $model->save();

        return 'Saved the Google title and description for '.$kind.' #'.$id.'.';
    }

    /* ───────────────────────────── helpers ───────────────────────────── */

    /**
     * Where the anchor goes: the byte offset and length of the anchor inside
     * the one occurrence of the sentence, refused unless that is unambiguous
     * and the spot is not already inside a link.
     *
     * @return array{0: int, 1: int}
     */
    public function linkPlace(string $body, string $sentence, string $anchor): array
    {
        if (mb_strlen($sentence) < 20 || $anchor === '' || ! str_contains($sentence, $anchor)) {
            throw new \InvalidArgumentException('sentence must be text copied exactly from the article (20+ characters) and contain the anchor.');
        }

        if (substr_count($body, $sentence) !== 1) {
            throw new \InvalidArgumentException('The sentence must appear exactly once in the article as written (copy it from the article body, without tags inside it).');
        }

        $s = strpos($body, $sentence);

        if (substr_count($sentence, $anchor) !== 1) {
            throw new \InvalidArgumentException('The anchor must appear once in the sentence.');
        }

        $start = $s + strpos($sentence, $anchor);
        $before = substr($body, 0, $start);

        if (strripos($before, '<a ') !== false && strripos($before, '<a ') > (int) strripos($before, '</a>')) {
            throw new \InvalidArgumentException('That text is already inside a link.');
        }

        return [$start, strlen($anchor)];
    }

    /** Every href in the article is a page on this shop or an https source. */
    /** Every link in an article is a page on this shop, or one of the sources it declares (which the owner sees). */
    private function checkLinks(string $html, array $sources): void
    {
        preg_match_all('/href="([^"]*)"/i', $html, $m);

        foreach ($m[1] as $href) {
            $href = html_entity_decode($href);

            if ($this->internal($href) === '' && ! in_array(self::httpUrl($href), $sources, true)) {
                throw new \InvalidArgumentException('A link in the article is not a page on this shop or one of its listed sources: '.$href);
            }
        }
    }

    /** A path on this shop, or '' . */
    public function internal(string $u): string
    {
        $u = trim($u);
        $host = parse_url(url('/'), PHP_URL_HOST);

        if (preg_match('#^https?://#i', $u)) {
            if (strcasecmp((string) parse_url($u, PHP_URL_HOST), (string) $host) !== 0) {
                return '';
            }

            $u = (string) parse_url($u, PHP_URL_PATH);
        }

        return preg_match('#^/(?!/)[A-Za-z0-9\-._~/%]*$#', $u) ? $u : '';
    }

    private static function httpUrl(mixed $u): string
    {
        $u = trim(is_string($u) ? $u : '');

        return preg_match('#^https://[^\s"<>]{4,500}$#i', $u) ? $u : '';
    }

    /** @return list<int> */
    private function liveProducts(mixed $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', is_array($ids) ? array_slice($ids, 0, 12) : []))));

        if ($ids === []) {
            return [];
        }

        $live = Product::query()->visible()->whereIn('id', $ids)->where('stock_status', '!=', 'outofstock')->pluck('id')->map(fn ($i) => (int) $i)->all();

        return array_values(array_filter($ids, fn ($i) => in_array($i, $live, true)));
    }

    private function metaModel(string $kind, int $id): ?object
    {
        return match ($kind) {
            'post' => Post::query()->find($id),
            'product' => Product::query()->find($id),
            'category' => Category::query()->find($id),
            'brand' => Brand::query()->find($id),
            default => null,
        };
    }

    private static function text(mixed $v, int $max): string
    {
        $v = is_scalar($v) ? (string) $v : '';

        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', strip_tags($v))), 0, $max);
    }

    private static function need(string $v, string $what): string
    {
        if ($v === '') {
            throw new \InvalidArgumentException($what.' is required.');
        }

        return $v;
    }

    /* ─────────────────────────── the screen ──────────────────────────── */

    /** @return array<string, mixed> */
    public function screen(string $status): array
    {
        $status = in_array($status, ['pending', 'applied', 'rejected', 'failed', 'read'], true) ? $status : 'pending';
        $rows = DB::table('seo_proposals')->where('status', $status)->orderByDesc('id')->limit(200)->get();
        $counts = DB::table('seo_proposals')->select('status', DB::raw('count(*) as n'))->groupBy('status')->pluck('n', 'status')->all();

        $productIds = [];

        foreach ($rows as $r) {
            if ($r->type === 'article') {
                $productIds = array_merge($productIds, (array) (json_decode((string) $r->payload, true)['products'] ?? []));
            }
        }

        $names = $productIds === [] ? [] : Product::query()->whereIn('id', array_unique($productIds))->get(['id', 'name', 'slug'])
            ->mapWithKeys(fn (Product $p) => [$p->id => ['name' => (string) $p->name, 'url' => url($p->url())]])->all();

        return [
            'connected' => $this->hasToken(),
            'last_seen' => $this->lastSeen(),
            'search_console' => (new SearchConsoleSource)->configured(),
            'counts' => array_map('intval', $counts),
            'status' => $status,
            'proposals' => $rows->map(function ($r) use ($names) {
                $p = json_decode((string) $r->payload, true) ?: [];

                if ($r->type === 'article') {
                    $p['products'] = array_values(array_filter(array_map(fn ($id) => isset($names[$id]) ? ['id' => $id] + $names[$id] : null, (array) ($p['products'] ?? []))));
                }

                return [
                    'id' => (int) $r->id, 'type' => $r->type, 'status' => $r->status, 'title' => $r->title, 'why' => $r->why,
                    'keyword' => $r->keyword, 'target_type' => $r->target_type, 'target_id' => $r->target_id ? (int) $r->target_id : null,
                    'target_url' => $r->target_url, 'payload' => $p, 'result' => $r->result, 'note' => $r->note,
                    'created_at' => (string) $r->created_at, 'decided_at' => $r->decided_at ? (string) $r->decided_at : null,
                ];
            })->all(),
        ];
    }
}
