<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BrandBanner;
use App\Support\BrandBannerSet;
use App\Support\ImageVariants;
use App\Support\Locale;
use App\Support\Url;
use App\Support\UrlScheme;
use Illuminate\Support\Facades\DB;

/**
 * Brand banners: one banner per product, rotating in ONE live banner that
 * replaces the homepage banner when the owner turns the switch on
 * (Appearance → Banners → Brand banners).
 *
 * ── WHAT IT COSTS THE HOMEPAGE ──────────────────────────────────────────────
 *
 * Off (the shipped state): one read of the settings map every page has
 * already taken, and nothing else. On: ONE joined query for every banner,
 * its product and its brand, whatever the number of banners.
 *
 * ── WHAT COMES FROM WHERE ───────────────────────────────────────────────────
 *
 * The product's link and brand (name and page) are read live from the product.
 * The banner's own words (English and Arabic), colours, cut-out picture and
 * ingredient pictures are the row's. No price is ever shown (the owner).
 *
 * ── SECURE BY CONSTRUCTION ─────────────────────────────────────────────────
 *
 * Everything printed into a style attribute is a number this class computed
 * or a colour it rebuilt from validated hex; every word is escaped by Blade;
 * the button link is http(s) or a path on this shop; picture paths are
 * root-relative uploads/ paths with a picture extension and no "..".
 */
class BrandBanners
{
    /** The settings-map key of the switch. Off unless the owner turns it on. */
    public const SWITCH = 'brand_banners_on';

    /** The most banners the rotation draws. */
    public const MAX = 40;

    /** Ingredient pictures per banner. */
    public const MAX_ELEMENTS = 8;

    /** How much deeper than the stored colour each one is painted (the owner: "little bit dark"). */
    private const DEEPEN = [0.07, 0.12, 0, 0, 0.06, 0.09];

    /** The stored colours: background, big word, text, accent, light 1, light 2. */
    public const COLOUR_NAMES = ['bg', 'wd', 'ink', 'ac', 'b1', 'b2'];

    public const DEFAULT_COLOURS = ['#eff2d8', '#e0e6b3', '#343d10', '#77880f', '#fbfdf0', '#dde49a'];

    public function __construct(private SettingsService $settings) {}

    /** Is the switch on? A settings-map read, no query. */
    public function on(): bool
    {
        return in_array((string) $this->settings->get(self::SWITCH, '0'), ['1', 'true', 'on'], true);
    }

    public function setOn(bool $on): void
    {
        $this->settings->set(self::SWITCH, $on ? '1' : '0');
    }

    /** Phone height, % of the screen (the owner, 17 Dec: "give control over height on mobile, make it 60% by default"). */
    public const MOBILE_HEIGHT = 'brand_banners_mobile_h';

    public const MOBILE_HEIGHT_DEFAULT = 60;

    /** A whole number 40..90; anything else stored reads as the default. A settings-map read, no query. */
    public function mobileHeight(): int
    {
        $v = (string) $this->settings->get(self::MOBILE_HEIGHT, '');

        return ctype_digit($v) && (int) $v >= 40 && (int) $v <= 90 ? (int) $v : self::MOBILE_HEIGHT_DEFAULT;
    }

    public function setMobileHeight(int $pct): void
    {
        $this->settings->set(self::MOBILE_HEIGHT, (string) max(40, min(90, $pct)));
    }

    /**
     * Start on a random banner (the owner, 17 Dec: "the banners should load random upon each refresh /
     * page visits. i want give different experience to the visitors"). ON unless he switches it off:
     * an unset value reads as on, because he asked for it. Each visit starts on a different product,
     * then carries on in HIS order, so the drag-and-drop list still means something.
     */
    public const RANDOM = 'brand_banners_random';

    public function randomStart(): bool
    {
        return ! in_array((string) $this->settings->get(self::RANDOM, '1'), ['0', 'false', 'off'], true);
    }

    public function setRandomStart(bool $on): void
    {
        $this->settings->set(self::RANDOM, $on ? '1' : '0');
    }

    /**
     * The homepage's banner, or null to leave the default banner in place.
     *
     * Null when the switch is off (no query) or when no switched-on banner has
     * a published product (one query): the shop then draws exactly what it
     * drew before.
     *
     * @return array{0: BrandBannerSet, 1: list<array<string, mixed>>}|null
     */
    public function forHome(): ?array
    {
        if (! $this->on()) {
            return null;
        }

        $rows = $this->rows(true);

        if ($rows === []) {
            return null;
        }

        $ar = Locale::current() === 'ar';
        $slides = [];

        // A random first banner, the rest following in the owner's order. Rendered on the server, so the
        // banner a visitor sees first is still the one picture fetched at high priority -- no script,
        // no swap after paint, no layout shift.
        if (count($rows) > 1 && $this->randomStart()) {
            $at = random_int(0, count($rows) - 1);
            $rows = array_merge(array_slice($rows, $at), array_slice($rows, 0, $at));
        }

        foreach ($rows as $r) {
            $slides[] = $this->slide($r, $ar);
        }

        return [new BrandBannerSet, $slides];
    }

    /**
     * Banner rows with their product and brand, in one query.
     *
     * @return list<object>
     */
    public function rows(bool $live): array
    {
        $q = DB::table('brand_banners as bb')
            ->leftJoin('products as p', 'p.id', '=', 'bb.product_id')
            ->leftJoin('brands as b', 'b.id', '=', 'p.brand_id')
            ->select([
                'bb.*',
                'p.slug as p_slug', 'p.name as p_name', 'p.status as p_status', 'p.is_visible as p_visible',
                'b.slug as b_slug', 'b.name as b_name',
            ])
            ->orderBy('bb.position')->orderBy('bb.id');

        if ($live) {
            $q->where('bb.active', true)
                ->whereNotNull('bb.image')->where('bb.image', '!=', '')
                ->where('p.status', 'publish')
                ->where('p.is_visible', true)
                ->limit(self::MAX);
        }

        return $q->get()->all();
    }

    /**
     * One banner, ready for the template: every value either escaped there or
     * computed here from numbers.
     *
     * @return array<string, mixed>
     */
    /** Light bubble colours, one per bubble. */
    private const BUBBLE_TINTS = ['255,236,180', '200,245,225', '230,205,255', '255,210,190', '200,235,255', '255,200,225', '210,255,230'];

    /**
     * Each banner's own bubbles (the owner, 16 Dec: "each banner will have such
     * bubbles random positions, not same", and then "get rid of that big
     * bubbles"). Random but FIXED per banner: seeded by its id, so the page is
     * the same on every load and the HTML caches. Two medium, five small.
     * Numbers only: these strings are printed into a style attribute.
     *
     * @return list<string>
     */
    public static function bubbles(int $id): array
    {
        $n = 0;
        $r = static function (float $lo, float $hi) use ($id, &$n): float {
            $u = (crc32('kbbb'.$id.'-'.$n++) % 10007) / 10006;

            return $lo + ($hi - $lo) * $u;
        };
        $plan = [
            // [x from, x to, y from, y to, size from, size to, opacity]
            [0, 90, 0, 85, 8, 13, .85],
            [0, 90, 0, 85, 6, 10, .85],
            [0, 95, 0, 90, 3, 5.5, .9],
            [0, 95, 0, 90, 3, 5, .9],
            [0, 95, 0, 90, 2.4, 4.5, .9],
            [0, 95, 0, 90, 2.4, 4, .9],
            [0, 95, 0, 90, 2.4, 4, .9],
        ];
        $out = [];

        foreach ($plan as $i => [$x0, $x1, $y0, $y1, $s0, $s1, $o]) {
            $op = $o;
            $out[] = sprintf(
                '--x:%.1f%%;--y:%.1f%%;--s:%.1f;--d:%ds;--l:-%ds;--dx:%dcqw;--bo:%s;--bt:rgba(%s,.7)',
                $r($x0, $x1), $r($y0, $y1), $r($s0, $s1), (int) $r(11, 28), (int) $r(0, 9),
                $r(0, 1) < .5 ? -1 : 1, rtrim(rtrim(number_format($op, 2, '.', ''), '0'), '.'), self::BUBBLE_TINTS[$i]
            );
        }

        return $out;
    }

    public function slide(object $r, bool $ar): array
    {
        $pick = static fn (?string $ar1, ?string $en): string => $ar && trim((string) $ar1) !== '' ? (string) $ar1 : (string) $en;
        $tags = self::list($ar && self::list($r->tags_ar ?? null) !== [] ? $r->tags_ar : $r->tags);
        $brand = trim((string) ($r->b_name ?? ''));
        $brandUrl = ($r->b_slug ?? '') !== '' ? Url::to(UrlScheme::brand((string) $r->b_slug)) : '';
        $productUrl = Url::to('/product/'.$r->p_slug.'/');
        $button = self::safeLink((string) ($r->button_url ?? ''));
        $colours = self::colours($r->colors ?? null);
        $w = max(1, (int) $r->image_w);
        $h = max(1, (int) $r->image_h);
        $image = '/'.ltrim((string) $r->image, '/');

        return [
            'id' => (int) $r->id,
            'word' => (string) $r->word,
            'len' => max(4, mb_strlen((string) $r->word)),
            'title' => trim($pick($r->title_ar ?? null, $r->title ?? null)) !== '' ? trim($pick($r->title_ar ?? null, $r->title ?? null)) : (string) $r->p_name,
            'side' => $pick($r->side_ar ?? null, $r->side ?? null),
            'description' => $pick($r->description_ar ?? null, $r->description ?? null),
            'tags' => array_slice($tags, 0, 4),
            'brand' => $brand,
            'brandUrl' => $brandUrl,
            'productUrl' => $productUrl,
            'buttonUrl' => $button !== '' ? $button : ($brandUrl !== '' ? $brandUrl : $productUrl),
            'image' => $image,
            'imageUrl' => self::src($image),
            'srcset' => ImageVariants::available() ? ImageVariants::detailSrcsetFor($image) : '',
            'thumb' => self::thumb($image),
            'w' => $w,
            'h' => $h,
            'aspect' => number_format($w / $h, 4, '.', ''),
            'small' => (bool) $r->small,
            'paint' => self::paint($colours),
            'elements' => self::elements($r->elements ?? null),
            'bubbles' => self::bubbles((int) $r->id),
        ];
    }

    /**
     * The colour variables of one banner, in the order the script sets them:
     * bg, wd, ink, ac, b1, b2, sh1, sh2, ln, ln2. Rebuilt from validated hex, so they
     * can be printed into a style attribute.
     *
     * @param  list<string>  $c
     * @return list<string>
     */
    public static function paint(array $c): array
    {
        $out = [];

        // Blue and violet backgrounds read darker than pinks, greens and yellows at
        // the same lightness, so they are deepened half as much (the owner, 16 Dec:
        // "if the banner has dark color, like blue etc. then make more lighter").
        $hue = self::hsl($c[0])[0];
        $hue = fmod($hue + 360, 360);
        $f = $hue >= 185 && $hue <= 300 ? 0.5 : 1.0;

        foreach ($c as $i => $hex) {
            $out[] = self::DEEPEN[$i] > 0 ? self::deep($hex, self::DEEPEN[$i] * $f, $f) : $hex;
        }

        // The product's outer shadow: a very light glow in the colour opposite the accent's hue.
        $hue = (int) round(fmod(self::hsl($c[3])[0] + 540, 360));
        $out[] = 'hsla('.$hue.',70%,72%,.38)';
        $out[] = 'hsla('.$hue.',45%,40%,.13)';

        // The text colour at 24% (tag outlines) and 15% (the progress bar's track).
        $n = hexdec(substr($c[2], 1));
        $rgb = (($n >> 16) & 255).','.(($n >> 8) & 255).','.($n & 255);
        $out[] = 'rgba('.$rgb.',.24)';
        $out[] = 'rgba('.$rgb.',.15)';

        return $out;
    }

    /** The colour variables as a style attribute value. */
    public static function styleFor(array $paint): string
    {
        $names = ['bg', 'wd', 'ink', 'ac', 'b1', 'b2', 'sh1', 'sh2', 'ln', 'ln2'];
        $css = '';

        foreach ($names as $i => $n) {
            $css .= '--'.$n.':'.$paint[$i].';';
        }

        return $css;
    }

    /** A touch deeper: lightness down, saturation up 15%, hue kept. Matches the preview. */
    public static function deep(string $hex, float $dl, float $f = 1.0): string
    {
        [$h, $s, $l] = self::hsl($hex);

        return 'hsl('.((int) round(fmod($h + 360, 360))).','.((int) round(min(1, $s * (1 + 0.15 * $f)) * 100)).'%,'.((int) round(($l - $dl) * 100)).'%)';
    }

    /** @return array{0: float, 1: float, 2: float} hue in degrees, saturation and lightness 0..1 */
    private static function hsl(string $hex): array
    {
        $n = hexdec(substr($hex, 1));
        $r = (($n >> 16) & 255) / 255;
        $g = (($n >> 8) & 255) / 255;
        $b = ($n & 255) / 255;
        $mx = max($r, $g, $b);
        $mn = min($r, $g, $b);
        $l = ($mx + $mn) / 2;
        $d = $mx - $mn;
        $h = 0.0;
        $s = 0.0;

        if ($d > 0) {
            $s = $d / (1 - abs(2 * $l - 1));
            $h = $mx === $r ? fmod(($g - $b) / $d, 6) : ($mx === $g ? ($b - $r) / $d + 2 : ($r - $g) / $d + 4);
            $h *= 60;
        }

        return [$h, $s, $l];
    }

    /**
     * The ingredient pictures, each placed the way the preview places them.
     *
     * @return list<array<string, mixed>>
     */
    public static function elements(mixed $raw): array
    {
        $out = [];

        foreach (self::cleanElements($raw) as $i => $e) {
            if (! $e['on']) {
                continue;
            }

            $c = $e['y'] + $e['s'] * 0.4;
            $yb = (int) round($c < 40 ? max(12, $c) : max(80, $c));
            $src = '/'.$e['src'];

            $out[] = [
                'src' => $src,
                'url' => self::src($src),
                'srcset' => ImageVariants::available() ? ImageVariants::srcsetFor($src) : '',
                'w' => $e['iw'],
                'h' => $e['ih'],
                'side' => $e['x'] < 50 ? 'L' : 'R',
                'mid' => $yb > 24 && $yb < 76,
                // Numbers only: this string is printed into a style attribute.
                'style' => '--yb:'.$yb
                    .';--gp:'.number_format(min(4, max(0.5, abs($e['x'] - 50) / 6)), 1, '.', '')
                    .';--y:'.((int) round(min(92, max(8, ($e['y'] - 25) / 64 * 100 + $e['s'] / 2))))
                    .';--w:'.self::num($e['s'])
                    .';--r:'.self::num($e['r']).'deg;--i:'.$i
                    .($e['blur'] > 0 ? ';--f:blur('.self::num($e['blur']).'px)' : '')
                    .($e['op'] < 1 ? ';--o:'.self::num($e['op']) : ''),
                'd' => self::num($e['d']),
            ];
        }

        return $out;
    }

    private static function num(float|int $n): string
    {
        $s = rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');

        return $s === '-0' || $s === '' ? '0' : $s;
    }

    /** A stored uploads/ path to the URL it is served from. */
    public static function src(string $path): string
    {
        return Banners::imageUrl(ltrim($path, '/'));
    }

    /** The small copy the round buttons show: the shipped t- file, else the picture's 200px copy, else the picture. */
    public static function thumb(string $image): string
    {
        $rel = ltrim($image, '/');
        $t = dirname($rel).'/t-'.basename($rel);

        if (is_file(rtrim(public_path(), '/').'/'.$t)) {
            return self::src($t);
        }

        if (ImageVariants::available()) {
            $set = ImageVariants::srcsetFor($image);

            if ($set !== '' && preg_match('/^(\S+)\s+200w/', $set, $m) === 1) {
                return $m[1];
            }
        }

        return self::src($rel);
    }

    // ── validation, shared by the admin and the template ─────────────────────

    /** @return list<string> */
    public static function list(mixed $raw): array
    {
        $v = is_string($raw) ? json_decode($raw, true) : $raw;

        if (! is_array($v)) {
            return [];
        }

        $out = [];

        foreach ($v as $t) {
            $t = trim(strip_tags((string) (is_scalar($t) ? $t : '')));

            if ($t !== '') {
                $out[] = mb_substr($t, 0, 40);
            }
        }

        return array_slice($out, 0, 4);
    }

    /** @return list<string> six #rrggbb colours; anything unreadable falls back to the default */
    public static function colours(mixed $raw): array
    {
        $v = is_string($raw) ? json_decode($raw, true) : $raw;
        $out = [];

        foreach (self::DEFAULT_COLOURS as $i => $def) {
            $c = is_array($v) && isset($v[$i]) && is_string($v[$i]) ? strtolower(trim($v[$i])) : '';
            $out[] = preg_match('/^#[0-9a-f]{6}$/', $c) === 1 ? $c : $def;
        }

        return $out;
    }

    /** A picture path stored by this feature: uploads/…, a picture extension, nothing else. */
    public static function cleanPath(mixed $raw): string
    {
        $p = trim((string) (is_scalar($raw) ? $raw : ''));

        // Full URLs of this shop's own uploads come back to their path.
        if (preg_match('#^https?://[^/]+/(.*)$#i', $p, $m) === 1) {
            $p = $m[1];
        }

        $p = ltrim($p, '/');
        $at = strpos($p, 'uploads/');
        $p = $at === false ? '' : substr($p, $at);

        if ($p === '' || str_contains($p, '..') || str_contains($p, '\\') || preg_match('#^uploads/[A-Za-z0-9._/\-]+\.(webp|png|jpe?g|avif)$#i', $p) !== 1) {
            return '';
        }

        return $p;
    }

    /**
     * Ingredient pictures, each clamped to the ranges the admin offers.
     *
     * @return list<array{src: string, iw: int, ih: int, x: float, y: float, s: float, r: float, d: float, blur: float, op: float, on: bool}>
     */
    public static function cleanElements(mixed $raw): array
    {
        $v = is_string($raw) ? json_decode($raw, true) : $raw;
        $out = [];

        if (! is_array($v)) {
            return [];
        }

        $f = static fn (array $e, string $k, float $min, float $max, float $def): float => is_numeric($e[$k] ?? null) ? max($min, min($max, (float) $e[$k])) : $def;

        foreach ($v as $e) {
            if (! is_array($e) || count($out) >= self::MAX_ELEMENTS) {
                continue;
            }

            $src = self::cleanPath($e['src'] ?? '');

            if ($src === '') {
                continue;
            }

            $out[] = [
                'src' => $src,
                'iw' => (int) $f($e, 'iw', 1, 4000, 400),
                'ih' => (int) $f($e, 'ih', 1, 4000, 400),
                'x' => $f($e, 'x', 0, 100, 30),
                'y' => $f($e, 'y', 0, 100, 60),
                's' => $f($e, 's', 2, 60, 16),
                'r' => $f($e, 'r', -180, 180, 0),
                'd' => $f($e, 'd', 4, 30, 10),
                'blur' => $f($e, 'blur', 0, 4, 0),
                'op' => $f($e, 'op', 0.3, 1, 1),
                'on' => ! array_key_exists('on', $e) || (bool) $e['on'],
            ];
        }

        return $out;
    }

    /** The button link: http(s) or a path on this shop, else ''. */
    public static function safeLink(string $raw): string
    {
        $u = trim($raw);

        if ($u === '') {
            return '';
        }

        if (preg_match('#^https?://[^\s<>"\']+$#i', $u) === 1) {
            return $u;
        }

        if (preg_match('#^/(?!/)[^\s<>"\'\\\\]*$#', $u) === 1) {
            return Url::to($u);
        }

        return '';
    }

    // ── admin ────────────────────────────────────────────────────────────────

    /** Every banner for the admin list, with the product and brand it shows. */
    public function adminList(): array
    {
        $out = [];

        foreach ($this->rows(false) as $r) {
            $out[] = [
                'id' => (int) $r->id,
                'product_id' => $r->product_id !== null ? (int) $r->product_id : null,
                'product' => (string) ($r->p_name ?? ''),
                'product_live' => ($r->p_status ?? '') === 'publish' && (bool) ($r->p_visible ?? false),
                'brand' => (string) ($r->b_name ?? ''),
                'word' => (string) $r->word,
                'title' => (string) ($r->title ?? ''),
                'title_ar' => (string) ($r->title_ar ?? ''),
                'side' => (string) ($r->side ?? ''),
                'side_ar' => (string) ($r->side_ar ?? ''),
                'description' => (string) ($r->description ?? ''),
                'description_ar' => (string) ($r->description_ar ?? ''),
                'tags' => self::list($r->tags),
                'tags_ar' => self::list($r->tags_ar),
                'button_url' => (string) ($r->button_url ?? ''),
                'colors' => self::colours($r->colors),
                'image' => (string) $r->image,
                'image_url' => $r->image ? self::src((string) $r->image) : '',
                'thumb' => $r->image ? self::thumb('/'.$r->image) : '',
                'image_w' => (int) $r->image_w,
                'image_h' => (int) $r->image_h,
                'small' => (bool) $r->small,
                'elements' => array_map(static fn ($e) => $e + ['url' => self::src($e['src'])], self::cleanElements($r->elements)),
                'active' => (bool) $r->active,
                'position' => (int) $r->position,
            ];
        }

        return $out;
    }

    /**
     * Saves one banner's edits. Only keys present are written, each cleaned.
     *
     * @param  array<string, mixed>  $in
     * @return array{ok: bool, error?: string}
     */
    public function save(BrandBanner $b, array $in): array
    {
        $str = static fn (mixed $v, int $max): string => mb_substr(trim(strip_tags((string) (is_scalar($v) ? $v : ''))), 0, $max);

        foreach (['title' => 160, 'title_ar' => 160, 'side' => 60, 'side_ar' => 60, 'description' => 400, 'description_ar' => 400] as $k => $max) {
            if (array_key_exists($k, $in)) {
                $b->{$k} = $str($in[$k], $max);
            }
        }

        if (array_key_exists('word', $in)) {
            $w = mb_strtoupper($str($in['word'], 12));
            $w = (string) preg_replace('/[^\p{L}\p{N} \-&]/u', '', $w);
            $b->word = $w;
        }

        foreach (['tags', 'tags_ar'] as $k) {
            if (array_key_exists($k, $in)) {
                $b->{$k} = json_encode(self::list(is_array($in[$k]) ? $in[$k] : explode(',', (string) $in[$k])), JSON_UNESCAPED_UNICODE);
            }
        }

        if (array_key_exists('button_url', $in)) {
            $u = trim((string) $in['button_url']);

            if ($u !== '' && self::safeLink($u) === '') {
                return ['ok' => false, 'error' => 'The button link must start with https:// or with / (a page on this shop).'];
            }

            $b->button_url = $u === '' ? null : mb_substr($u, 0, 500);
        }

        if (array_key_exists('colors', $in)) {
            $b->colors = json_encode(self::colours($in['colors']));
        }

        if (array_key_exists('image', $in)) {
            $p = self::cleanPath($in['image']);

            if ($p === '') {
                return ['ok' => false, 'error' => 'Pick the product picture from the media library (a transparent WebP or PNG works best).'];
            }

            $size = ImageVariants::sizeOf('/'.$p);
            $b->image = $p;
            $b->image_w = (int) ($size[0] ?? $b->image_w ?: 600);
            $b->image_h = (int) ($size[1] ?? $b->image_h ?: 800);
        }

        if (array_key_exists('small', $in)) {
            $b->small = (bool) $in['small'];
        }

        if (array_key_exists('elements', $in)) {
            $els = self::cleanElements($in['elements']);

            foreach ($els as &$e) {
                $size = ImageVariants::sizeOf('/'.$e['src']);

                if (is_array($size) && ($size[0] ?? 0) > 0) {
                    $e['iw'] = (int) $size[0];
                    $e['ih'] = (int) $size[1];
                }
            }
            unset($e);

            $b->elements = json_encode($els);
        }

        if (array_key_exists('active', $in)) {
            $b->active = (bool) $in['active'];
        }

        if (array_key_exists('product_id', $in)) {
            $pid = (int) $in['product_id'];

            if ($pid < 1 || ! DB::table('products')->where('id', $pid)->exists()) {
                return ['ok' => false, 'error' => 'That product could not be found.'];
            }

            $b->product_id = $pid;
        }

        $b->save();

        return ['ok' => true];
    }

    /** A new banner for a product, with the words and colours left for the owner to set. */
    public function create(int $productId): ?BrandBanner
    {
        $p = DB::table('products')->where('id', $productId)->first(['id', 'name']);

        if ($p === null) {
            return null;
        }

        return BrandBanner::create([
            'product_id' => (int) $p->id,
            'word' => 'GLOW',
            'title' => null,
            'colors' => json_encode(self::DEFAULT_COLOURS),
            'tags' => '[]',
            'tags_ar' => '[]',
            'elements' => '[]',
            'image' => null,
            'active' => false,
            'position' => (int) BrandBanner::query()->max('position') + 1,
        ]);
    }

    /** @param list<int> $ids the new order, first to last */
    public function reorder(array $ids): void
    {
        $pos = 1;

        foreach ($ids as $id) {
            BrandBanner::query()->whereKey((int) $id)->update(['position' => $pos++]);
        }
    }
}
