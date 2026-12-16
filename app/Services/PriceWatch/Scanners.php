<?php

declare(strict_types=1);

namespace App\Services\PriceWatch;

/**
 * The two sites this server can read itself (Noon and Amazon refuse servers; the owner's Mac reads those).
 *
 *   Chemist Warehouse UAE  a Shopify store: /products/<handle>.js is the product's own JSON, prices in cents
 *                          (cents of a dirham = fils); /search/suggest.json finds a handle for a new product.
 *   Aster                  api.myaster.com: /commerce/product/stock/info gives price and stock for a SKU
 *                          (priceWithTax / ogPriceWithTax in AED); /uae/ae/search/api/search finds the SKU.
 *
 * Every request goes through SafeFetcher. Every number read is range-checked; a page that does not look like what
 * was measured on 15 Dec 2026 is recorded as an error on that row, never as a price.
 *
 * Results: ['found' => bool, 'in_stock' => ?bool, 'price_fils' => ?int, 'was_fils' => ?int, 'seller' => ?string,
 *           'url' => ?string, 'error' => ?string]
 */
final class Scanners
{
    private const CW = 'https://www.chemistwarehouse.ae';

    private const ASTER_API = 'https://api.myaster.com';

    private const ASTER_SITE = 'https://www.myaster.com/en/online-pharmacy';

    private const ASTER_ZONE = 'SDU11,OP20,DZ46,NZ15,OP51,OP52';

    /** A price above this is a parsing accident, not a K-beauty product (AED 10,000). */
    private const MAX_FILS = 1_000_000;

    /** Seconds before each retry of a read the site did not answer (tests set it to [0, 0]). @var list<int> */
    public static array $retryPause = [2, 6];

    /**
     * One saved page, read. A busy or slow answer (timeout, HTTP 429 / 5xx, a garbled reply) is tried twice more after
     * a short pause before it is called unreadable (16 Dec 2026: one Aster product showed "Could not read the page this
     * time" while Aster answered it a moment later with price and stock). A page that is not there, a bad id and a
     * refused address are final at once.
     *
     * @param array{url: string, external_id: ?string} $link
     */
    public static function scan(string $platform, array $link): array
    {
        $r = self::scanOnce($platform, $link);
        foreach (self::$retryPause as $wait) {
            if (! self::transient($r)) {
                break;
            }
            if ($wait > 0) {
                sleep($wait);
            }
            $r = self::scanOnce($platform, $link);
        }

        return $r;
    }

    private static function transient(array $r): bool
    {
        $e = (string) ($r['error'] ?? '');

        return $e !== '' && ! str_starts_with($e, 'bad ') && ! str_starts_with($e, 'refused') && $e !== 'checked from the Mac'
            && ! preg_match('/^HTTP (4(0[0-9]|1[0-9]))$/', $e);   // 4xx except 429 is the site's final word
    }

    private static function scanOnce(string $platform, array $link): array
    {
        try {
            return match ($platform) {
                'cw' => self::cw((string) ($link['external_id'] ?? '')),
                'aster' => self::aster((string) ($link['external_id'] ?? ''), (string) $link['url']),
                default => self::err('checked from the Mac'),
            };
        } catch (FetchRefused $e) {
            return self::err('refused: '.$e->getMessage());
        } catch (\Throwable) {
            return self::err('the site did not answer');
        }
    }

    public static function cw(string $handle): array
    {
        if (! preg_match('/^[a-z0-9][a-z0-9-]{0,180}$/', $handle)) {
            return self::err('bad product handle');
        }
        $url = self::CW.'/products/'.$handle;
        $r = SafeFetcher::get('cw', $url.'.js');
        if ($r['status'] === 404) {
            return ['found' => false, 'in_stock' => null, 'price_fils' => null, 'was_fils' => null, 'seller' => null, 'url' => $url, 'error' => null];
        }
        if ($r['status'] !== 200) {
            return self::err('HTTP '.$r['status']);
        }
        $j = json_decode($r['body'], true);
        if (! is_array($j) || ! array_key_exists('price', $j)) {
            return self::err('unexpected answer');
        }
        $price = self::fils($j['price'], 100);   // Shopify's .js answers in cents (5849 = AED 58.49), measured 15 Dec 2026
        if ($price === null) {
            return self::err('no price');
        }
        $was = self::fils($j['compare_at_price'] ?? null, 100);

        return ['found' => true, 'in_stock' => (bool) ($j['available'] ?? false), 'price_fils' => $price,
            'was_fils' => $was !== null && $was > $price ? $was : null, 'seller' => 'Chemist Warehouse', 'url' => $url, 'error' => null];
    }

    public static function aster(string $sku, string $url): array
    {
        if (! preg_match('/^\d{3,12}$/', $sku)) {
            return self::err('bad SKU');
        }
        $r = SafeFetcher::get('aster', self::ASTER_API.'/commerce/product/stock/info?pageType=pdp&skus='.$sku.'&languageCode=en');
        if ($r['status'] !== 200) {
            return self::err('HTTP '.$r['status']);
        }
        $j = json_decode($r['body'], true);
        $rows = is_array($j) && array_is_list($j) ? $j : (is_array($j['data'] ?? null) ? $j['data'] : null);
        if ($rows === null) {
            return self::err('unexpected answer');
        }
        foreach ($rows as $row) {
            if (! is_array($row) || (string) ($row['sku'] ?? '') !== $sku) {
                continue;
            }
            $v = is_array($row['variants'][0] ?? null) ? $row['variants'][0] : null;
            if ($v === null) {
                break;
            }
            $price = self::fils($v['priceWithTax'] ?? null, 1);
            if ($price === null) {
                return self::err('no price');
            }
            $was = self::fils($v['ogPriceWithTax'] ?? null, 1);
            $dp = is_array($v['deliveryPromise'] ?? null) ? $v['deliveryPromise'] : [];

            return ['found' => true, 'in_stock' => ! (bool) ($dp['isOutOfStock'] ?? false) && (int) ($dp['availableStock'] ?? 1) > 0,
                'price_fils' => $price, 'was_fils' => $was !== null && $was > $price ? $was : null, 'seller' => 'Aster',
                'url' => self::safeLink('aster', $url), 'error' => null];
        }

        return ['found' => false, 'in_stock' => null, 'price_fils' => null, 'was_fils' => null, 'seller' => null, 'url' => self::safeLink('aster', $url), 'error' => null];
    }

    /**
     * A suggested page for a product with no link yet, or null. Matcher decides: same brand, kind of product, size,
     * variant and words (see Matcher). Stored UNCONFIRMED -- shown with "Suggested match, confirm", never used as
     * the buy price until a person confirms it. $skip: page ids the owner already called a wrong match.
     *
     * @param  list<string>  $skip
     * @return array{url: string, external_id: string, title: string}|null
     */
    public static function discover(string $platform, string $brand, string $name, ?string $description = null, array $skip = [], ?string $query = null): ?array
    {
        $q = $query ?? self::searchQuery($brand, $name);
        if ($q === '' || $brand === '') {
            return null;
        }
        $cands = [];
        try {
            if ($platform === 'cw') {
                $r = SafeFetcher::get('cw', self::CW.'/search/suggest.json?q='.rawurlencode($q).'&resources%5Btype%5D=product&resources%5Blimit%5D=10');
                $items = json_decode($r['body'], true)['resources']['results']['products'] ?? [];
                foreach (is_array($items) ? $items : [] as $it) {
                    if (is_array($it) && isset($it['handle'], $it['title']) && self::sameBrand((string) ($it['vendor'] ?? ''), $brand)
                        && preg_match('/^[a-z0-9][a-z0-9-]{0,180}$/', (string) $it['handle'])) {
                        $cands[] = ['url' => self::CW.'/products/'.$it['handle'], 'external_id' => (string) $it['handle'], 'title' => (string) $it['title']];
                    }
                }
            } elseif ($platform === 'aster') {
                $r = SafeFetcher::get('aster', self::ASTER_API.'/uae/ae/search/api/search?page=0&pageSize=10&text='.rawurlencode($q).'&zone='.self::ASTER_ZONE);
                $items = json_decode($r['body'], true)['data'] ?? [];
                foreach (is_array($items) ? $items : [] as $it) {
                    $sku = (string) ($it['sku'] ?? '');
                    $path = (string) ($it['productUrl'] ?? '');
                    if (is_array($it) && preg_match('/^\d{3,12}$/', $sku) && self::sameBrand((string) ($it['brand'] ?? ''), $brand)
                        && preg_match('#^/p/[a-z0-9-]{1,200}/\d{3,12}$#', $path)) {
                        $cands[] = ['url' => self::ASTER_SITE.$path, 'external_id' => $sku, 'title' => (string) ($it['name'] ?? '')];
                    }
                }
            } else {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }

        return Matcher::best($brand, Matcher::product($brand, $name, $description), $cands, $skip);
    }

    /**
     * Noon / Amazon: the Mac runner searched the site and sent what the results page listed. The SHOP picks: the
     * link must be on the platform's own host and reduce to the canonical product page (Noon item code, Amazon
     * ASIN), and Matcher must accept the title (brand, kind, size, variant, words). Stored unconfirmed by the
     * caller, so it is never a buy price until a person confirms it.
     *
     * @param  array<int, mixed>  $cands  [{url, title}] as the runner sent them (untrusted)
     * @param  list<string>  $skip  page ids the owner already called a wrong match
     * @return array{url: string, external_id: string, title: string}|null
     */
    public static function pickRunnerSuggestion(string $platform, string $brand, string $name, array $cands, ?string $description = null, array $skip = []): ?array
    {
        if (trim($brand) === '' || ! in_array($platform, ['noon', 'amazon'], true)) {
            return null;
        }
        $ok = [];
        foreach (array_slice($cands, 0, 8) as $c) {
            if (! is_array($c) || ! is_string($c['url'] ?? null) || ! is_string($c['title'] ?? null) || mb_strlen($c['title']) > 400) {
                continue;
            }
            $url = self::canonicalRunnerUrl($platform, $c['url']);
            if ($url !== null) {
                $ok[] = ['url' => $url['url'], 'external_id' => $url['id'], 'title' => mb_substr(trim(preg_replace('/\s+/u', ' ', $c['title']) ?? ''), 0, 200)];
            }
        }

        return Matcher::best($brand, Matcher::product($brand, $name, $description), $ok, $skip);
    }

    /**
     * Pages the owner called "Wrong match", per product and site: never suggested for that product again.
     *
     * @param  array<int, int>  $productIds
     * @return array<string, list<string>>  "product|platform" => [external id, ...]
     */
    public static function rejected(array $productIds): array
    {
        $out = [];
        if ($productIds !== [] && \Illuminate\Support\Facades\Schema::hasTable('price_watch_rejects')) {
            foreach (\Illuminate\Support\Facades\DB::table('price_watch_rejects')->whereIn('product_id', $productIds)->get(['product_id', 'platform', 'external_id']) as $r) {
                $out[$r->product_id.'|'.$r->platform][] = (string) $r->external_id;
            }
        }

        return $out;
    }

    /** What to type into a site's search box for a product: its brand, then its name without the brand. */
    public static function searchQuery(string $brand, string $name): string
    {
        $rest = preg_replace('/[\s\x{00A0}]+[-–—][\s\x{00A0}]+/u', ' ', self::stripBrand($name, $brand)) ?? '';

        return mb_substr(trim(preg_replace('/\s+/u', ' ', $brand.' '.$rest) ?? ''), 0, 150);
    }

    /** @return array{url: string, id: string}|null  Noon /uae-en/<slug>/<CODE>/p/ or Amazon /dp/<ASIN>, rebuilt from scratch (no query, no tracking). */
    public static function canonicalRunnerUrl(string $platform, string $url): ?array
    {
        if (self::safeLink($platform, $url) === null) {
            return null;
        }
        $path = (string) parse_url($url, PHP_URL_PATH);
        if ($platform === 'noon' && preg_match('#^/uae-en/([a-z0-9-]{1,200})/([A-Z0-9]{8,30})/p/?$#', $path, $m)) {
            return ['url' => 'https://www.noon.com/uae-en/'.$m[1].'/'.$m[2].'/p/', 'id' => $m[2]];
        }
        if ($platform === 'amazon' && preg_match('#/(?:dp|gp/product)/([A-Z0-9]{10})(?:[/?]|$)#', $path, $m)) {
            return ['url' => 'https://www.amazon.ae/dp/'.$m[1], 'id' => $m[1]];
        }

        return null;
    }

    private static function stripBrand(string $name, string $brand): string
    {
        $n = preg_replace('/^\s*'.preg_quote($brand, '/').'\s*[-–—:]?\s*/iu', '', $name) ?? $name;

        return trim($n);
    }

    private static function sameBrand(string $a, string $b): bool
    {
        $n = fn ($s) => preg_replace('/[^a-z0-9]/', '', strtolower($s));

        return $n($a) !== '' && $n($a) === $n($b);
    }

    /** A number in the site's unit -> fils. $perUnit: how many of that unit make one AED (Aster answers in AED: 1; Chemist Warehouse in cents: 100). */
    private static function fils(mixed $v, int $perUnit): ?int
    {
        if (! is_int($v) && ! is_float($v) && ! (is_string($v) && is_numeric($v))) {
            return null;
        }
        $f = (int) round(((float) $v) * (100 / $perUnit));

        return $f > 0 && $f <= self::MAX_FILS ? $f : null;
    }

    /** Only a link on the platform's own https host is ever kept or printed. */
    public static function safeLink(string $platform, ?string $url): ?string
    {
        $u = parse_url((string) $url);
        if (! is_array($u) || ($u['scheme'] ?? '') !== 'https' || ! isset($u['host']) || ! Platforms::hostAllowed($platform, (string) $u['host'])
            || isset($u['user']) || isset($u['pass']) || isset($u['port']) || strlen((string) $url) > 500) {
            return null;
        }

        return (string) $url;
    }

    private static function err(string $why): array
    {
        return ['found' => false, 'in_stock' => null, 'price_fils' => null, 'was_fils' => null, 'seller' => null, 'url' => null, 'error' => mb_substr($why, 0, 191)];
    }
}
