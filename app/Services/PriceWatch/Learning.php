<?php

declare(strict_types=1);

namespace App\Services\PriceWatch;

use Illuminate\Support\Facades\DB;

/**
 * How Prices Updates trains itself (16 Dec 2026, the owner: "the system must train itself"). Four habits, each from
 * something it already sees, none of them able to invent a price:
 *
 *  1. A site earns trust from the owner's own verdicts. Every Confirm / Wrong match on a suggested or auto-matched
 *     page is one decision. With at least MIN_DECISIONS of the last WINDOW and none of the last WINDOW wrong more
 *     often than MAX_WRONG_RATE, the site is trusted, and an EXACT match there (Matcher::sure: every meaningful word
 *     both ways, our size known and the same) confirms itself as "auto-matched". One Wrong match on an auto-match
 *     pulls the site back under the line, so it goes back to asking.
 *  2. A search that found nothing waits before it is tried again: 6 days, then 12, 24, at most 48.
 *  3. Each retry asks the site differently: the full name, then without sizes and pack words, then brand + 3 words.
 *  4. A saved page that reads as gone 3 times in a row is dropped, and the product is searched for afresh.
 */
final class Learning
{
    public const MIN_DECISIONS = 8;

    public const WINDOW = 30;

    public const MAX_WRONG_RATE = 0.05;

    public const GONE_LIMIT = 3;

    /** One verdict from the owner on a page the system picked. */
    public static function decided(string $platform, bool $right): void
    {
        DB::table('price_watch_decisions')->insert(['platform' => $platform, 'right' => $right, 'created_at' => now()]);
        // only the last WINDOW verdicts of a site count, so only they are kept: the table stays a few dozen rows
        $keepFrom = DB::table('price_watch_decisions')->where('platform', $platform)->orderByDesc('id')->skip(self::WINDOW - 1)->value('id');
        if ($keepFrom !== null) {
            DB::table('price_watch_decisions')->where('platform', $platform)->where('id', '<', $keepFrom)->delete();
        }
    }

    /**
     * Each site's record over its last WINDOW verdicts. One query for every site.
     *
     * @return array<string, array{right: int, wrong: int, trusted: bool}>
     */
    public static function summary(): array
    {
        $out = [];
        foreach (Platforms::keys() as $k) {
            $out[$k] = ['right' => 0, 'wrong' => 0, 'trusted' => false];
        }
        $rows = DB::table('price_watch_decisions')->get(['platform', 'right']);   // at most WINDOW per site (decided())
        foreach ($rows as $r) {
            if (isset($out[$r->platform])) {
                $out[$r->platform][$r->right ? 'right' : 'wrong']++;
            }
        }
        foreach ($out as $k => $s) {
            $n = $s['right'] + $s['wrong'];
            $out[$k]['trusted'] = $n >= self::MIN_DECISIONS && $s['wrong'] / $n <= self::MAX_WRONG_RATE;
        }

        return $out;
    }

    /** Whether a picked page confirms itself: the site is trusted and the match is exact. */
    public static function confirmsItself(bool $trusted, string $brand, string $name, ?string $description, string $title): bool
    {
        return $trusted && Matcher::sure($brand, Matcher::product($brand, $name, $description), $title);
    }

    /** Days to wait before searching again after $misses searches in a row found nothing. */
    public static function waitDays(int $misses): int
    {
        return min(48, 6 * 2 ** max(0, min(4, $misses - 1)));
    }

    /**
     * The searches that are due, from price_watch_searches rows.
     *
     * @param  iterable<object>  $rows  {product_id, platform, searched_at, misses}
     * @return array<string, int>  "product|platform" => misses, for every product NOT yet due again
     */
    public static function waiting(iterable $rows): array
    {
        $now = now()->getTimestamp();
        $out = [];
        foreach ($rows as $r) {
            $misses = (int) ($r->misses ?? 1);
            $at = $r->searched_at === null ? 0 : strtotime((string) $r->searched_at);
            if ($at !== false && $at + self::waitDays($misses) * 86400 > $now) {
                $out[$r->product_id.'|'.$r->platform] = $misses;
            }
        }

        return $out;
    }

    /** @return array<string, int>  "product|platform" => searches in a row that found nothing */
    public static function misses(array $productIds): array
    {
        $out = [];
        foreach (DB::table('price_watch_searches')->whereIn('product_id', $productIds ?: [0])->get(['product_id', 'platform', 'misses']) as $r) {
            $out[$r->product_id.'|'.$r->platform] = (int) $r->misses;
        }

        return $out;
    }

    /** Record one search: found a page (misses back to 0) or nothing (one more miss). */
    public static function searched(int $productId, string $platform, bool $found, int $previousMisses): void
    {
        DB::table('price_watch_searches')->upsert([['product_id' => $productId, 'platform' => $platform, 'searched_at' => now(),
            'misses' => $found ? 0 : min(60000, $previousMisses + 1)]], ['product_id', 'platform'], ['searched_at', 'misses']);
    }

    /** What to type into the site's search box on this try: each miss asks more broadly. */
    public static function query(string $brand, string $name, int $misses): string
    {
        $full = Scanners::searchQuery($brand, $name);
        if ($misses < 1) {
            return $full;
        }
        $rest = trim(mb_substr($full, mb_strlen($brand)));
        $plain = preg_replace('/\b\d+(?:[.,]\d+)?\s*(?:ml|g|gr|gm|kg|l|oz|fl\.?\s*oz|pcs?|pieces?|sheets?|pads?|ea|s)\b\.?|\bpack\s+of\s+\d+\S*|\b(?:x\s*\d+|\d+\s*x)\b|\b\d+\s*(?:pack|set)\b/iu', ' ', $rest) ?? $rest;
        $plain = trim(preg_replace('/\s+/u', ' ', preg_replace('/[()\[\],+&\/]+/u', ' ', $plain) ?? $plain) ?? '');
        if ($misses >= 2) {
            $plain = implode(' ', array_slice(preg_split('/\s+/u', $plain) ?: [], 0, 3));
        }

        return mb_substr(trim($brand.' '.$plain), 0, 150);
    }

    /**
     * After a page was read: a found page clears its run of misses; a page that answered "gone" (not found, no error)
     * adds one, and at GONE_LIMIT the link is dropped and the product's search memory with it, so the next check
     * looks for the product's new page. A page that could not be read (an error) proves nothing and changes nothing.
     */
    public static function pageRead(int $productId, string $platform, ?string $url, bool $found, ?string $error): void
    {
        if ($url === null || $error !== null) {
            return;
        }
        $q = DB::table('price_watch_links')->where('product_id', $productId)->where('platform', $platform)->where('url', $url);
        if ($found) {
            (clone $q)->where('misses', '>', 0)->update(['misses' => 0]);

            return;
        }
        (clone $q)->increment('misses');
        if ((clone $q)->where('misses', '>=', self::GONE_LIMIT)->delete() > 0) {
            DB::table('price_watch_searches')->where('product_id', $productId)->where('platform', $platform)->delete();
        }
    }
}
