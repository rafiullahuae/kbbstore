<?php

declare(strict_types=1);

namespace App\Services\SeoDesk;

use App\Models\Brand;
use App\Models\Media;
use App\Models\Category;
use App\Models\Post;
use App\Models\Product;
use App\Support\CoverImage;
use App\Support\ImageVariants;
use App\Support\RichText;
use App\Support\RoutineConcerns;
use App\Support\Url;
use App\Support\UrlScheme;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Store -> SEO Desk (17 Dec 2026).
 *
 * The owner's brief: research where the shop is losing in Google, find the
 * low-competition searches, write the articles and routine guides, plan the
 * internal links -- and "everything must come to me for approval with proper
 * directions, positions, pages links". And, the same day: "i don't want to
 * depend on any third party stuff or secrets".
 *
 * The researcher is a scheduled Claude session on the owner's own plan,
 * following docs/SEO-DESK-PLAYBOOK.md. It reads only the public shop, like any
 * visitor, and its weekly round reaches the desk one of two ways:
 *  - the owner drops the file on the SEO Desk (importText(), behind the admin
 *    login and the owner-only capability seo.desk); or
 *  - the owner, a few hours later: "i don't want to upload the seo file etc.
 *    the claude should take care of such thing" -- so "Connect Claude" makes
 *    ONE key here (no third party; only its sha256 is stored). With it the
 *    researcher may do exactly two things (SeoDesk\AgentController): send a
 *    round, which lands on the waiting list through the same importText(), and
 *    read back the owner's own decisions so it never repeats a rejected idea.
 *    The key cannot publish, edit, delete or read anything else, and "Turn
 *    off" kills it at once.
 * Each proposal becomes a row in seo_proposals and nothing on the shop changes
 * until the owner presses Approve, which calls apply().
 *
 * Proposals name pages by their public address (what the researcher can see);
 * resolve() turns an address back into the product, collection, brand or
 * article it belongs to, and a proposal naming a page that does not exist is
 * refused with the reason.
 *
 * Safety, because the researcher's words end up on the shop:
 *  - article HTML passes RichText::clean() on the way in AND again on approve;
 *  - every link points at a page on this shop, or at a source the article
 *    lists (which the owner sees on the card);
 *  - every product must exist and be on sale, checked on import and again on
 *    approve, since the shop may have changed in between;
 *  - an internal link is applied only when its exact sentence is still in the
 *    article once, with the anchor inside it once and not already a link;
 *  - something the owner already rejected cannot come back in a later file.
 */
final class SeoDesk
{
    public const TYPES = ['article', 'cover', 'link', 'meta', 'report'];

    /**
     * Article formats (the owner, 29 Dec 2026: "all your blogs in same format. i want different
     * formats, different lengths etc."). Every article names one; a round may not repeat one, and
     * an article may not share the format of the desk's last article proposal.
     */
    public const FORMATS = ['guide', 'routine', 'comparison', 'myth-vs-fact', 'q-and-a', 'checklist', 'ingredient-explainer', 'quick-read'];

    /** The cover rules (the owner, 29 Dec: "don't give anything for approval without images"). */
    public const COVER_MAX_BYTES = 2_621_440;

    public const COVER_MAX_PIXELS = 25_000_000;

    public const COVER_MIN_W = 1200;

    public const COVER_MIN_H = 600;

    public const COVER_OUT_W = 1600;

    public const COVER_DIR = 'uploads/seo-desk';

    public const HEADLINE_MAX = 120;

    public const MAX_PER_CALL = 30;

    public const MAX_PENDING = 120;

    /** A round carries its covers as data URLs (≤ 2.5 MB each, ~3.4 MB as base64), so 16 MB. */
    public const MAX_FILE = 16_000_000;

    /** @var list<string> formats already used by articles in the round being read */
    private array $roundFormats = [];

    /** sha256 of the last cover read, for "never reuse a cover" */
    private string $coverSha = '';

    public const KEY_HASH = 'seo_desk_key_hash';

    public const SEEN = 'seo_desk_claude_seen';

    /* ─────────────────── the one key ("Connect Claude") ─────────────────── */

    /** A new key, shown to the owner once; any older key stops working. */
    public function newKey(): string
    {
        $key = 'kbbseo_'.Str::random(48);
        app(SettingsService::class)->set(self::KEY_HASH, hash('sha256', $key));
        Cache::forget(self::SEEN);

        return $key;
    }

    public function revokeKey(): void
    {
        app(SettingsService::class)->set(self::KEY_HASH, '');
        Cache::forget(self::SEEN);
    }

    public function connected(): bool
    {
        return strlen((string) app(SettingsService::class)->get(self::KEY_HASH, '')) === 64;
    }

    /** Constant-time; no key set means nobody gets in. */
    public function checkKey(?string $given): bool
    {
        $hash = (string) app(SettingsService::class)->get(self::KEY_HASH, '');

        if (strlen($hash) !== 64 || ! is_string($given) || strlen($given) < 20 || strlen($given) > 200) {
            return false;
        }

        if (! hash_equals($hash, hash('sha256', $given))) {
            return false;
        }

        Cache::put(self::SEEN, now()->getTimestamp(), now()->addDays(120));

        return true;
    }

    public function lastSeen(): ?int
    {
        $t = Cache::get(self::SEEN);

        return is_int($t) ? $t : null;
    }

    /**
     * What the researcher may read back: the owner's own decisions on its
     * earlier ideas (title, type, page, status, his note) and what is still
     * waiting, so it follows his reasons and never repeats itself. No customer,
     * order or shop data -- the public site already shows the rest.
     *
     * @return array<string, mixed>
     */
    public function notes(): array
    {
        $rows = DB::table('seo_proposals')->orderByDesc('id')->limit(300)
            ->get(['type', 'status', 'title', 'keyword', 'target_url', 'note', 'batch', 'created_at', 'decided_at', 'payload']);

        return [
            'waiting' => $rows->where('status', 'pending')->count(),
            'room' => max(0, self::MAX_PENDING - $rows->where('status', 'pending')->count()),
            'decisions' => $rows->map(fn ($r) => [
                'type' => $r->type, 'status' => $r->status, 'title' => $r->title, 'keyword' => $r->keyword,
                'url' => $r->target_url, 'owner_note' => $r->note, 'round' => $r->batch,
                'sent' => (string) $r->created_at, 'decided' => $r->decided_at ? (string) $r->decided_at : null,
                // So the next round can rotate formats: the article's format, nothing else of its payload.
                'format' => $r->type === 'article' ? ((json_decode((string) $r->payload, true) ?: [])['format'] ?? null) : null,
            ])->values()->all(),
        ];
    }

    /**
     * The researcher's weekly file, as text (the screen reads the dropped file
     * in the browser and sends its contents). {"round": "...", "proposals": [...]}
     * or a bare list.
     *
     * @return array{saved: list<int>, refused: list<array{index: int, title: string, error: string}>, round: string}
     */
    public function importText(string $raw, string $name = ''): array
    {
        if (strlen($raw) > self::MAX_FILE) {
            return ['saved' => [], 'refused' => [['index' => -1, 'title' => '', 'error' => 'That file is too big to be a researcher\'s round.']], 'round' => ''];
        }

        $data = json_decode(ltrim($raw, "\xEF\xBB\xBF \t\r\n"), true);

        if (! is_array($data)) {
            return ['saved' => [], 'refused' => [['index' => -1, 'title' => '', 'error' => 'That is not a researcher\'s file. Drop the .json file from the weekly SEO round.']], 'round' => ''];
        }

        $list = array_is_list($data) ? $data : ($data['proposals'] ?? null);
        $round = self::text(array_is_list($data) ? '' : ($data['round'] ?? ''), 40) ?: self::text(pathinfo($name, PATHINFO_FILENAME), 40);

        return $this->ingest($list, $round) + ['round' => $round];
    }

    /**
     * The page a public address belongs to, or null.
     *
     * @return array{0: string, 1: object}|null  [post|product|category|brand, model]
     */
    public function resolve(string $url): ?array
    {
        $path = $this->internal($url);

        if ($path === '') {
            return null;
        }

        $prefix = rtrim(Url::to('/'), '/');

        if ($prefix !== '' && str_starts_with($path, $prefix.'/')) {
            $path = substr($path, strlen($prefix));
        }

        $path = '/'.trim(rawurldecode($path), '/').'/';
        $tail = fn (string $base) => str_starts_with($path, $base) ? trim(substr($path, strlen($base)), '/') : null;

        if (($s = $tail(UrlScheme::PRODUCT_BASE)) !== null && $s !== '' && ! str_contains($s, '/')) {
            $m = Product::query()->where('slug', $s)->first();

            return $m ? ['product', $m] : null;
        }

        if (($s = $tail(UrlScheme::BLOG_BASE)) !== null && $s !== '' && ! str_contains($s, '/')) {
            $m = Post::query()->where('slug', $s)->first();

            return $m ? ['post', $m] : null;
        }

        if (($s = $tail(UrlScheme::BRAND_BASE)) !== null && $s !== '' && ! str_contains($s, '/')) {
            $m = Brand::query()->where('slug', $s)->first();

            return $m ? ['brand', $m] : null;
        }

        if (($s = $tail(UrlScheme::COLLECTION_BASE)) !== null && $s !== '') {
            $m = Category::query()->where('path', $s)->first()
                ?? Category::query()->where('slug', basename($s))->first();

            return $m ? ['category', $m] : null;
        }

        return null;
    }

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
            return ['saved' => [], 'refused' => [['index' => -1, 'title' => '', 'error' => 'The file has no list of proposals in it.']]];
        }

        $pending = DB::table('seo_proposals')->where('status', 'pending')->count();
        $this->roundFormats = [];

        foreach (array_slice($list, 0, self::MAX_PER_CALL) as $i => $raw) {
            if ($pending >= self::MAX_PENDING) {
                $refused[] = ['index' => $i, 'title' => is_array($raw) ? self::text($raw['title'] ?? '', 200) : '', 'error' => 'The owner already has '.self::MAX_PENDING.' proposals waiting. Wait for decisions.'];

                continue;
            }

            try {
                $row = $this->validate(is_array($raw) ? $raw : []);
            } catch (\InvalidArgumentException $e) {
                $refused[] = ['index' => $i, 'title' => is_array($raw) ? self::text($raw['title'] ?? '', 200) : '', 'error' => $e->getMessage()];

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
            $refused[] = ['index' => self::MAX_PER_CALL, 'title' => '', 'error' => 'Only '.self::MAX_PER_CALL.' proposals per call; the rest were not read.'];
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

        // A round sent twice (Claude retrying after a dropped connection) must not give the owner the same
        // report twice. Everything else already refuses a repeat through notAgain().
        if ($type === 'report' && DB::table('seo_proposals')->where('type', 'report')->where('title', $base['title'])->exists()) {
            throw new \InvalidArgumentException('This report is already on the desk.');
        }

        return $base + match ($type) {
            'article' => $this->validArticle($in),
            'cover' => $this->validCover($in),
            'link' => $this->validLink($in),
            'meta' => $this->validMeta($in),
            'report' => ['payload' => json_encode([
                'html' => self::need(RichText::clean((string) ($in['html'] ?? '')), 'html'),
                'rankings' => $this->rankings($in['rankings'] ?? []),
            ], JSON_UNESCAPED_UNICODE)],
        };
    }

    private function validArticle(array $in): array
    {
        $title = self::need(self::text($in['title'] ?? '', 200), 'title');
        $headline = self::text($in['headline'] ?? '', 1000);

        // The card title is what the OWNER reads ("New article: ..."); the article's own H1 is
        // `headline`. Before it existed the card title went onto the shop as the post title.
        if ($headline === '' || mb_strlen($headline) > self::HEADLINE_MAX) {
            throw new \InvalidArgumentException('headline is required: the article\'s own title as shoppers will read it (its H1, at most '.self::HEADLINE_MAX.' characters, no "New article:" in front).');
        }

        $slug = Str::slug(self::text($in['slug'] ?? $headline, 120));

        if ($slug === '') {
            throw new \InvalidArgumentException('slug is empty.');
        }

        if (Post::query()->where('slug', $slug)->exists()) {
            throw new \InvalidArgumentException('An article already uses the address /blog/'.$slug.'/. Propose links into it or a different angle.');
        }

        $this->notAgain('article', fn ($q) => $q->where('target_url', url(Url::to(UrlScheme::article($slug)))), 'this article');

        $body = RichText::clean((string) ($in['body_html'] ?? ''));

        if (mb_strlen(RichText::toText($body)) < 600) {
            throw new \InvalidArgumentException('body_html is too short to be a useful article (600 characters of text at least).');
        }

        $sources = array_values(array_unique(array_filter(array_map(fn ($s) => self::httpUrl($s), array_slice(is_array($in['sources'] ?? null) ? $in['sources'] : [], 0, 12)))));
        $this->checkLinks($body, $sources);

        $products = $this->liveProducts($in['products'] ?? []);
        $format = $this->articleFormat($in['format'] ?? null);
        $cover = $this->storeCover($this->coverImage($in['cover'] ?? null, 'article'), $slug);
        $this->roundFormats[] = $format;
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
            'target_url' => url(Url::to(UrlScheme::article($slug))),
            'payload' => json_encode([
                'slug' => $slug,
                'title' => $title,
                'headline' => $headline,
                'format' => $format,
                'cover' => $cover['path'],
                'cover_sha' => $cover['sha'],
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

    /** A new cover for an article the shop already has: {type: cover, title, why, url: /blog/<slug>/, cover}. */
    private function validCover(array $in): array
    {
        $found = $this->resolve((string) ($in['url'] ?? ''));
        $post = $found && $found[0] === 'post' ? $found[1] : null;

        if (! $post) {
            throw new \InvalidArgumentException('url must be the address of an article on the shop (/blog/...): a cover is for an article that exists.');
        }

        if (DB::table('seo_proposals')->where('type', 'cover')->where('status', 'pending')->where('target_id', $post->id)->exists()) {
            throw new \InvalidArgumentException('You already have a new cover for this article waiting on the desk.');
        }

        $cover = $this->storeCover($this->coverImage($in['cover'] ?? null, 'cover'), (string) $post->slug);

        return [
            'target_type' => 'post',
            'target_id' => (int) $post->id,
            'target_url' => url(Url::to(UrlScheme::article((string) $post->slug))),
            'payload' => json_encode(['cover' => $cover['path'], 'cover_sha' => $cover['sha'], 'current_cover' => CoverImage::src((string) $post->cover)], JSON_UNESCAPED_UNICODE),
        ];
    }

    private function articleFormat(mixed $given): string
    {
        $format = is_string($given) ? strtolower(trim($given)) : '';

        if (! in_array($format, self::FORMATS, true)) {
            throw new \InvalidArgumentException('format is required, one of: '.implode(', ', self::FORMATS).'. Rotate them so no two articles look alike.');
        }

        if (in_array($format, $this->roundFormats, true)) {
            throw new \InvalidArgumentException('This round already has a "'.$format.'" article. Every article in a round needs a different format, so readers get variety.');
        }

        $last = json_decode((string) DB::table('seo_proposals')->where('type', 'article')->orderByDesc('id')->value('payload'), true);

        if (is_array($last) && ($last['format'] ?? null) === $format) {
            throw new \InvalidArgumentException('The last article sent to the desk was a "'.$format.'" too. Use a different format (and length) from the previous article.');
        }

        return $format;
    }

    /**
     * The cover, checked fail-closed: a data URL of real PNG, JPEG or WebP pixels (the declared
     * type is not trusted; GD decides), at most 2.5 MB and 25 megapixels (read from the header
     * BEFORE decoding), at least 1200x600, and about 2:1 because the article page draws covers
     * 16:8. What comes back is a fresh GD image at most 1600 wide: nothing but pixels survives.
     */
    private function coverImage(mixed $given, string $for): \GdImage
    {
        $fail = function (string $detail) use ($for): never {
            throw new \InvalidArgumentException(($for === 'article' ? 'Every article needs a cover designed for its content' : 'The cover is not usable')
                .': cover = a data URL (data:image/webp, jpeg or png;base64,...), 1600x800 made with tools/seo-desk/poster.cjs (at least '
                .self::COVER_MIN_W.'x'.self::COVER_MIN_H.', width/height 1.7 to 2.3, at most 2.5 MB). '.$detail);
        };

        $data = is_string($given) ? trim($given) : '';

        if ($data === '') {
            $fail('This one has none.');
        }

        if (! preg_match('#^data:image/(?:webp|jpeg|jpg|png);base64,#i', $data, $m)) {
            $fail('This is not a PNG, JPEG or WebP data URL.');
        }

        $b64 = preg_replace('/\s+/', '', substr($data, strlen($m[0]))) ?? '';

        if (strlen($b64) > intdiv(self::COVER_MAX_BYTES + 2, 3) * 4) {
            $fail('This one is larger than 2.5 MB.');
        }

        $bytes = base64_decode($b64, true);

        if ($bytes === false || $bytes === '' || strlen($bytes) > self::COVER_MAX_BYTES) {
            $fail('Its base64 does not decode, or it is larger than 2.5 MB.');
        }

        $info = @getimagesizefromstring($bytes);

        if (! is_array($info) || ! in_array($info[2] ?? 0, [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
            $fail('Its bytes are not a PNG, JPEG or WebP picture.');
        }

        [$w, $h] = [(int) $info[0], (int) $info[1]];

        if ($w < 1 || $h < 1 || $w * $h > self::COVER_MAX_PIXELS) {
            $fail('It is over 25 megapixels.');
        }

        if ($w < self::COVER_MIN_W || $h < self::COVER_MIN_H) {
            $fail('It is '.$w.'x'.$h.', too small.');
        }

        $ratio = $w / $h;

        if ($ratio < 1.7 || $ratio > 2.3) {
            $fail('It is '.$w.'x'.$h.', the wrong shape.');
        }

        try {
            $img = @imagecreatefromstring($bytes);
        } catch (\Throwable) {
            $img = false;
        }

        if (! $img instanceof \GdImage) {
            $fail('Its pixels do not decode.');
        }

        imagepalettetotruecolor($img);
        $outW = min($w, self::COVER_OUT_W);
        $outH = (int) round($h * $outW / $w);
        $out = imagecreatetruecolor($outW, $outH);
        imagefill($out, 0, 0, (int) imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $img, 0, 0, 0, 0, $outW, $outH, $w, $h);
        imagedestroy($img);

        $this->coverSha = hash('sha256', $bytes);

        if (DB::table('seo_proposals')->whereIn('type', ['article', 'cover'])->where('payload', 'like', '%"cover_sha":"'.$this->coverSha.'"%')->exists()) {
            imagedestroy($out);
            throw new \InvalidArgumentException('This picture was already sent to the desk. Never reuse a cover: design a new one for this article.');
        }

        return $out;
    }

    /** @return array{path: string, sha: string} the stored WebP, relative to the web root */
    private function storeCover(\GdImage $img, string $slug): array
    {
        $dir = public_path(self::COVER_DIR);

        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            imagedestroy($img);
            throw new \InvalidArgumentException('The shop could not save the cover (its uploads folder is not writable). Nothing was added.');
        }

        $rel = self::COVER_DIR.'/'.(Str::slug(mb_substr($slug, 0, 80)) ?: 'cover').'-'.bin2hex(random_bytes(4)).'.webp';
        $ok = imagewebp($img, public_path($rel), 82);
        imagedestroy($img);

        if (! $ok) {
            @unlink(public_path($rel));
            throw new \InvalidArgumentException('The shop could not save the cover. Nothing was added.');
        }

        return ['path' => $rel, 'sha' => $this->coverSha];
    }

    /** The desk's own cover file for a card, deleted when the card is turned down; never anything else. */
    private function dropCover(array $p): void
    {
        $rel = (string) ($p['cover'] ?? '');

        if (preg_match('#^'.preg_quote(self::COVER_DIR, '#').'/[a-z0-9-]+-[0-9a-f]{8}\.webp$#', $rel) && is_file(public_path($rel))) {
            @unlink(public_path($rel));
        }
    }

    /** The shop's H1 for an article: its headline; older cards had only the card title, so its label goes. */
    public static function headlineOf(array $p, string $slug = ''): string
    {
        $h = trim((string) ($p['headline'] ?? ''));

        if ($h === '') {
            $h = trim((string) preg_replace('/^\s*(?:new\s+article|article|routine\s+guide|routine)\s*[:\-\x{2013}\x{2014}]\s*/iu', '', (string) ($p['title'] ?? '')));
        }

        return $h !== '' ? $h : Str::headline($slug);
    }

    private function validLink(array $in): array
    {
        $source = $this->resolve((string) ($in['source_url'] ?? ''));
        $post = $source && $source[0] === 'post' ? $source[1] : null;

        if (! $post) {
            throw new \InvalidArgumentException('source_url must be the address of an article on the shop (/blog/...): links are added inside articles.');
        }

        $sentence = self::text($in['sentence'] ?? '', 600);
        $anchor = self::text($in['anchor'] ?? '', 120);
        $url = self::need($this->internal((string) ($in['url'] ?? '')), 'url (a page on this shop)');

        if (! $this->resolve($url)) {
            throw new \InvalidArgumentException('The link goes to '.$url.', which is not a product, collection, brand or article on the shop.');
        }

        $this->notAgain('link', fn ($q) => $q->where('target_id', $post->id), 'this link',
            fn (array $p) => ($p['url'] ?? '') === $url && ($p['anchor'] ?? '') === $anchor);

        $this->linkPlace((string) $post->body, $sentence, $anchor);

        return [
            'target_type' => 'post',
            'target_id' => (int) $post->id,
            'target_url' => url(Url::to(UrlScheme::article((string) $post->slug))),
            'payload' => json_encode(['sentence' => $sentence, 'anchor' => $anchor, 'url' => $url, 'position' => self::text($in['position'] ?? '', 200)], JSON_UNESCAPED_UNICODE),
        ];
    }

    private function validMeta(array $in): array
    {
        $found = $this->resolve((string) ($in['url'] ?? ''));

        if (! $found) {
            throw new \InvalidArgumentException('url must be the address of a product, collection, brand or article on the shop.');
        }

        [$kind, $model] = $found;
        $this->notAgain('meta', fn ($q) => $q->where('target_type', $kind)->where('target_id', $model->id), 'a new title for this page');

        $title = self::text($in['meta_title'] ?? '', 70);
        $desc = self::text($in['meta_description'] ?? '', 170);

        if ($title === '' && $desc === '') {
            throw new \InvalidArgumentException('Give meta_title, meta_description or both.');
        }

        $current = \App\Support\ProductSeo::normalise(is_array($model->seo) ? $model->seo : null) ?? [];

        return [
            'target_type' => $kind,
            'target_id' => (int) $model->id,
            'target_url' => url($kind === 'post' ? Url::to(UrlScheme::article((string) $model->slug)) : $model->url()),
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
                'cover' => $this->applyCover((int) $row->target_id, $p),
                'link' => $this->applyLink((int) $row->target_id, $p),
                'meta' => $this->applyMeta((string) $row->target_type, (int) $row->target_id, $p, $opts),
                'report' => 'Marked as read.',
            };
        } catch (\InvalidArgumentException $e) {
            $this->decide($id, 'failed', $e->getMessage(), $by, null);
            $this->dropCover($p);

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
        $this->dropCover(json_decode((string) $row->payload, true) ?: []);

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

        $cover = $this->coverUrl($p);

        $seo = array_filter(['title' => (string) ($p['meta_title'] ?? ''), 'desc' => (string) ($p['meta_description'] ?? '')], fn ($v) => $v !== '');

        $post = new Post;
        $post->slug = $slug;
        $post->title = self::headlineOf($p, $slug);
        $post->excerpt = (string) ($p['excerpt'] ?? '') ?: null;
        $post->body = $body;
        $post->tag = (string) ($p['tag'] ?? '') ?: null;
        $post->author = 'K-Beauty Bliss';
        $post->status = $publish ? 'published' : 'draft';
        $post->published_at = $publish ? now() : null;
        $post->seo = $seo === [] ? null : $seo;

        if ($cover !== null) {
            $post->cover = $cover;
        }

        $post->save();

        return ($publish ? 'Published at ' : 'Saved as a draft at ').'/blog/'.$slug.'/ (Content -> Articles to edit).';
    }

    private function applyCover(int $postId, array $p): string
    {
        $post = Post::query()->find($postId);

        if (! $post) {
            throw new \InvalidArgumentException('The article no longer exists.');
        }

        $cover = $this->coverUrl($p) ?? throw new \InvalidArgumentException('The cover file is no longer on the shop.');
        $post->cover = $cover;
        $post->save();

        return 'New cover on "'.$post->title.'".';
    }

    /** The public URL of the card's stored cover, or null when it has none (an older card) or the file is gone. */
    private function coverUrl(array $p): ?string
    {
        $rel = (string) ($p['cover'] ?? '');

        if (! preg_match('#^'.preg_quote(self::COVER_DIR, '#').'/[a-z0-9-]+-[0-9a-f]{8}\.webp$#', $rel) || ! is_file(public_path($rel))) {
            return null;
        }

        return Media::urlFor($rel);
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
            $bare = fn ($h) => preg_replace('/^www\./i', '', (string) $h);

            if (strcasecmp($bare(parse_url($u, PHP_URL_HOST)), $bare($host)) !== 0) {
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
        $ids = array_values(array_unique(array_filter(array_map(function ($v) {
            if (is_int($v) || (is_string($v) && ctype_digit($v))) {
                return (int) $v;
            }

            $f = is_string($v) ? $this->resolve($v) : null;

            return $f && $f[0] === 'product' ? (int) $f[1]->id : 0;
        }, is_array($ids) ? array_slice($ids, 0, 12) : []))));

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

    /**
     * The same suggestion again: refused while one is waiting, and for good once
     * the owner has rejected it (their "no" is not re-asked every week).
     */
    private function notAgain(string $type, \Closure $same, string $what, ?\Closure $payload = null): void
    {
        $row = DB::table('seo_proposals')->where('type', $type)->whereIn('status', ['pending', 'rejected'])
            ->where($same)->orderByDesc('id')->limit(50)->get(['status', 'note', 'payload'])
            ->first(fn ($r) => $payload === null || $payload(json_decode((string) $r->payload, true) ?: []));

        if ($row) {
            throw new \InvalidArgumentException($row->status === 'pending'
                ? 'You already have '.$what.' waiting on the desk.'
                : 'You rejected '.$what.' before'.($row->note ? ' ("'.$row->note.'")' : '').'.');
        }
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

    /**
     * The race for Google, as the researcher saw it in its own search that week (the owner, 17 Dec:
     * "the main goal is to get ranking asap in google, and ahead of the competitors"). Not Search
     * Console -- there is no key for it, by his choice -- so the screen says "as seen on <date>".
     * Every field is clipped and typed: a keyword, OUR page (a path on this shop, or nothing), a
     * position 1..100 or null for "not in the first pages", and up to five competitor domains.
     *
     * @return list<array{keyword: string, url: string, position: ?int, leaders: list<string>, checked: string}>
     */
    private function rankings(mixed $raw): array
    {
        $out = [];

        foreach (array_slice(is_array($raw) ? array_values($raw) : [], 0, 30) as $r) {
            if (! is_array($r) || ($kw = self::text($r['keyword'] ?? '', 120)) === '') {
                continue;
            }

            $url = $this->internal((string) ($r['url'] ?? ''));
            $pos = filter_var($r['position'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
            $leaders = [];

            foreach (array_slice(is_array($r['leaders'] ?? null) ? array_values($r['leaders']) : [], 0, 20) as $d) {
                $d = strtolower(preg_replace('#^(https?://)?(www\.)?#i', '', trim((string) $d)) ?? '');
                $d = explode('/', $d)[0];

                if (preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+$/', $d) && ! in_array($d, $leaders, true)) {
                    $leaders[] = $d;
                }

                if (count($leaders) === 5) {
                    break;
                }
            }

            $checked = (string) ($r['checked'] ?? '');
            $out[] = [
                'keyword' => $kw,
                'url' => $url !== '' ? self::text($url, 300) : '',
                'position' => $pos === false ? null : $pos,
                'leaders' => $leaders,
                'checked' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $checked) ? $checked : '',
            ];
        }

        return $out;
    }

    /**
     * The dashboard: the latest race with its movement since the report before, and eight weeks of
     * what was sent and what went live. Two queries, however long the desk's history grows.
     *
     * @return array<string, mixed>
     */
    private function dashboard(): array
    {
        $reports = DB::table('seo_proposals')->where('type', 'report')->orderByDesc('id')->limit(2)->get(['payload', 'created_at']);
        $now = (array) (json_decode((string) ($reports[0]->payload ?? ''), true)['rankings'] ?? []);
        $before = [];

        foreach ((array) (json_decode((string) ($reports[1]->payload ?? ''), true)['rankings'] ?? []) as $r) {
            $before[mb_strtolower((string) ($r['keyword'] ?? ''))] = $r['position'] ?? null;
        }

        $race = array_map(function ($r) use ($before) {
            $k = mb_strtolower((string) $r['keyword']);
            $was = array_key_exists($k, $before) ? $before[$k] : 'new';

            return $r + ['was' => $was];
        }, $now);

        // Eight ISO weeks, oldest first, Monday-dated.
        $start = now()->startOfWeek()->subWeeks(7);
        $weeks = [];

        for ($i = 0; $i < 8; $i++) {
            $d = $start->copy()->addWeeks($i);
            $weeks[$d->format('o-W')] = ['week' => $d->format('Y-m-d'), 'sent' => 0, 'article' => 0, 'link' => 0, 'meta' => 0];
        }

        $rows = DB::table('seo_proposals')->where(fn ($q) => $q->where('created_at', '>=', $start)->orWhere('decided_at', '>=', $start))
            ->where('type', '!=', 'report')->limit(5000)->get(['type', 'status', 'created_at', 'decided_at']);

        foreach ($rows as $r) {
            $c = \Illuminate\Support\Carbon::parse((string) $r->created_at)->format('o-W');

            if (isset($weeks[$c])) {
                $weeks[$c]['sent']++;
            }

            if ($r->status === 'applied' && $r->decided_at) {
                $d = \Illuminate\Support\Carbon::parse((string) $r->decided_at)->format('o-W');

                if (isset($weeks[$d], $weeks[$d][$r->type])) {
                    $weeks[$d][$r->type]++;
                }
            }
        }

        return ['race' => $race, 'race_at' => $reports[0]->created_at ?? null, 'weeks' => array_values($weeks)];
    }

    /* ─────────────────────────── the screen ──────────────────────────── */

    /** @return array<string, mixed> */
    public function screen(string $status): array
    {
        $status = in_array($status, ['pending', 'applied', 'rejected', 'failed', 'read'], true) ? $status : 'pending';
        $rows = DB::table('seo_proposals')->where('status', $status)->orderByDesc('id')->limit(200)->get();
        $counts = DB::table('seo_proposals')->select('status', DB::raw('count(*) as n'))->groupBy('status')->pluck('n', 'status')->all();
        $done = DB::table('seo_proposals')->where('status', 'applied')->select('type', DB::raw('count(*) as n'))->groupBy('type')->pluck('n', 'type')->all();
        $last = DB::table('seo_proposals')->orderByDesc('id')->first(['batch', 'created_at']);

        $productIds = [];

        foreach ($rows as $r) {
            if ($r->type === 'article') {
                $productIds = array_merge($productIds, (array) (json_decode((string) $r->payload, true)['products'] ?? []));
            }
        }

        // One query for every product on the page, however many cards there are.
        $cards = $productIds === [] ? [] : Product::query()->whereIn('id', array_unique(array_map('intval', $productIds)))
            ->get(['id', 'name', 'slug', 'image', 'stock_status', 'is_visible', 'status'])
            ->mapWithKeys(fn (Product $p) => [$p->id => [
                'name' => (string) $p->name, 'url' => url($p->url()),
                'thumb' => $p->image ? ImageVariants::variantUrl((string) $p->image, 200) : '',
                'live' => $p->stock_status !== 'outofstock' && (bool) $p->is_visible && $p->status === 'publish',
            ]])->all();

        return [
            'claude' => ['connected' => $this->connected(), 'last_seen' => $this->lastSeen()],
            'dashboard' => $this->dashboard(),
            'counts' => array_map('intval', $counts),
            'done' => array_map('intval', $done),
            'last_round' => $last ? ['name' => (string) ($last->batch ?? ''), 'at' => (string) $last->created_at] : null,
            'status' => $status,
            'proposals' => $rows->map(function ($r) use ($cards) {
                $p = json_decode((string) $r->payload, true) ?: [];

                if (in_array($r->type, ['article', 'cover'], true)) {
                    $rel = (string) ($p['cover'] ?? '');
                    $p['cover_url'] = preg_match('#^'.preg_quote(self::COVER_DIR, '#').'/[a-z0-9-]+-[0-9a-f]{8}\.webp$#', $rel) ? asset($rel) : null;
                    unset($p['cover_sha']);
                }

                if ($r->type === 'article') {
                    $p['products'] = array_values(array_filter(array_map(fn ($id) => isset($cards[$id]) ? ['id' => (int) $id] + $cards[$id] : null, (array) ($p['products'] ?? []))));
                }

                return [
                    'id' => (int) $r->id, 'type' => $r->type, 'status' => $r->status, 'title' => $r->title, 'why' => $r->why,
                    'keyword' => $r->keyword, 'target_type' => $r->target_type, 'target_id' => $r->target_id ? (int) $r->target_id : null,
                    'target_url' => $r->target_url, 'payload' => $p, 'result' => $r->result, 'note' => $r->note, 'round' => $r->batch,
                    'created_at' => (string) $r->created_at, 'decided_at' => $r->decided_at ? (string) $r->decided_at : null,
                ];
            })->all(),
        ];
    }
}
