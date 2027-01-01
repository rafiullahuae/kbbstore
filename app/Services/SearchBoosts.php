<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * CUSTOM SEARCH: the products the owner adds to a search (Store -> Site Search
 * -> Custom Search; the owner, 1 January 2027):
 *
 *   "people searched on our website Hair serum, and we have 6-8 products, but
 *    VT hair serum had the exact name and appeared in search, the rest should
 *    also appear ... if keyword people type long but having our set words,
 *    like Best Hair serum ... the additional results which we set should come
 *    as mixed."
 *
 * A rule is a few phrases and an ordered list of products. A search triggers a
 * rule when one of its phrases appears in it as whole words, in order: "hair
 * serum" fires on "Hair Serum", "best hair serum", "hair serums for dry hair"
 * and "HAIR-SERUM", never on "hairserum" or "hair and serum". Case, punctuation
 * and extra spaces are ignored; a word matches its plural ("serum"/"serums",
 * "brush"/"brushes"); Arabic matches across hamza forms, taa marbuta and
 * diacritics. A rule set to "Exact search" fires only when the whole search is
 * the phrase.
 *
 * COST. Every rule is read in ONE statement and then served from cache until
 * the owner saves a change (flush()). A search that triggers nothing costs one
 * cache read and no query. The storefront filters the products through its own
 * visible() scope, so a product that is hidden, deleted or drafted after it was
 * picked simply stops showing; a rule never resurrects it.
 */
final class SearchBoosts
{
    public const CACHE_KEY = 'kbb.search.boosts.v1';

    public const PLACEMENTS = ['mixed', 'first', 'after'];

    public const MATCHES = ['contains', 'exact'];

    public const MAX_TERMS = 20;

    public const MAX_PRODUCTS = 48;

    public const MAX_RULES = 500;

    /**
     * The compiled rules and a version string for cache keys.
     *
     * @return array{v: string, rules: list<array{id: int, words: list<list<string>>, ids: list<int>, placement: string, match: string}>}
     */
    public static function compiled(): array
    {
        try {
            $c = Cache::rememberForever(self::CACHE_KEY, fn () => self::compile());
        } catch (\Throwable) {
            return ['v' => '0', 'rules' => []];
        }

        return is_array($c) && isset($c['rules'], $c['v']) ? $c : ['v' => '0', 'rules' => []];
    }

    /** Part of every cache key a boosted answer is stored under. */
    public static function version(): string
    {
        return self::compiled()['v'];
    }

    /** '' while there are no rules (every cache key as it was), else '.b<version>'. */
    public static function keyPart(): string
    {
        $c = self::compiled();

        return $c['rules'] === [] ? '' : '.b'.$c['v'];
    }

    public static function flush(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (\Throwable) {
            // The next compile() rebuilds it; nothing else to do.
        }
    }

    /**
     * What a search adds: the products of every rule it triggers, in rule
     * order, each once. Placement is that of the strongest rule (the longest
     * phrase that matched). Null when nothing fires.
     *
     * @return array{ids: list<int>, placement: string, rules: list<int>, phrase: string, whole: bool}|null
     */
    public static function forQuery(string $query): ?array
    {
        $rules = self::compiled()['rules'];

        if ($rules === [] || trim($query) === '') {
            return null;
        }

        $q = self::words($query);

        if ($q === []) {
            return null;
        }

        $ids = [];
        $fired = [];
        $placement = null;
        $phrase = null;
        $best = -1;

        foreach ($rules as $rule) {
            $len = self::firedLength($q, $rule['words'], $rule['match']);

            if ($len === 0) {
                continue;
            }

            $fired[] = $rule['id'];

            if ($len > $best) {
                [$best, $placement] = [$len, $rule['placement']];
                $phrase = self::matchedPhrase($q, $rule);
            }

            foreach ($rule['ids'] as $id) {
                $ids[$id] = true;
            }
        }

        return $fired === [] ? null : ['ids' => array_keys($ids), 'placement' => $placement ?? 'mixed', 'rules' => $fired,
            'phrase' => $phrase ?? '', 'whole' => count($q) === $best];
    }

    /**
     * Mixes the owner's rows into the search's own, each once (by $key),
     * at most $limit rows unless the search itself already had more.
     *
     *   mixed  the search's best match stays first, then one added product,
     *          one found product, and so on ("VT hair serum" keeps #1)
     *   first  the added products, in the owner's order, then the found ones
     *   after  the found products, then the added ones
     *
     * @param  list<array<string, mixed>>  $found
     * @param  list<array<string, mixed>>  $added
     * @return list<array<string, mixed>>
     */
    public static function mix(array $found, array $added, string $placement, int $limit, string $key = 'url'): array
    {
        $seen = [];
        foreach ($found as $row) {
            $seen[(string) ($row[$key] ?? '')] = true;
        }

        $added = array_values(array_filter($added, function ($row) use (&$seen, $key) {
            $k = (string) ($row[$key] ?? '');

            if ($k === '' || isset($seen[$k])) {
                return false;
            }

            return $seen[$k] = true;
        }));

        if ($added === []) {
            return $found;
        }

        if ($placement === 'first') {
            $out = array_merge($added, $found);
        } elseif ($placement === 'after') {
            $out = array_merge($found, $added);
        } else {
            $out = [];
            $n = max(count($found), count($added));
            for ($i = 0; $i < $n; $i++) {
                if (isset($found[$i])) {
                    $out[] = $found[$i];
                }
                if (isset($added[$i])) {
                    $out[] = $added[$i];
                }
            }
        }

        return array_slice($out, 0, max($limit, count($found)));
    }

    /**
     * A search's words: lower case, punctuation and symbols as spaces, Arabic
     * letter forms folded, diacritics dropped.
     *
     * @return list<string>
     */
    public static function words(string $text): array
    {
        $t = mb_strtolower($text, 'UTF-8');
        $t = (string) preg_replace('/\p{Mn}+/u', '', $t);
        $t = strtr($t, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ؤ' => 'و', 'ئ' => 'ي', 'ـ' => '']);
        $t = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $t);

        return array_values(array_filter(explode(' ', trim($t)), fn ($w) => $w !== ''));
    }

    /** A phrase as the admin shows and stores it: words, single spaces. */
    public static function clean(string $phrase): string
    {
        $p = trim((string) preg_replace('/\s+/u', ' ', strip_tags($phrase)));

        return mb_substr($p, 0, 60);
    }

    /**
     * Does any phrase fire on these words? The length (in words) of the
     * longest one that does, or 0.
     *
     * @param  list<string>  $q
     * @param  list<list<string>>  $phrases
     */
    public static function firedLength(array $q, array $phrases, string $match = 'contains'): int
    {
        $best = 0;

        foreach ($phrases as $p) {
            $n = count($p);

            if ($n === 0 || $n > count($q) || ($match === 'exact' && $n !== count($q))) {
                continue;
            }

            for ($i = 0; $i + $n <= count($q); $i++) {
                $all = true;
                for ($j = 0; $j < $n; $j++) {
                    if (! self::sameWord($q[$i + $j], $p[$j])) {
                        $all = false;
                        break;
                    }
                }
                if ($all) {
                    $best = max($best, $n);
                    break;
                }
            }
        }

        return $best;
    }

    /**
     * The phrase of a rule that fired, as written in the rule (normalised): the
     * search the shop runs for "the actual results" when the shopper typed more
     * than the phrase ("best hair serum" -> "hair serum").
     */
    private static function matchedPhrase(array $q, array $rule): string
    {
        [$best, $len] = ['', 0];
        foreach ($rule['words'] as $i => $w) {
            if (count($w) > $len && self::firedLength($q, [$w], $rule['match']) > 0) {
                [$best, $len] = [$rule['phrases'][$i] ?? implode(' ', $w), count($w)];
            }
        }

        return $best;
    }

    /** One word against another, a plural ("serums", "brushes") counting. */
    public static function sameWord(string $a, string $b): bool
    {
        if ($a === $b) {
            return true;
        }

        if (mb_strlen($a) < 3 || mb_strlen($b) < 3 || preg_match('/^[a-z]+$/', $a.$b) !== 1) {
            return false;
        }

        return $a === $b.'s' || $b === $a.'s' || $a === $b.'es' || $b === $a.'es';
    }

    /** Whether a single phrase fires on a search (the admin's "Try a search"). */
    public static function phraseFires(string $query, string $phrase, string $match = 'contains'): bool
    {
        return self::firedLength(self::words($query), [self::words($phrase)], $match) > 0;
    }

    /** @return array{v: string, rules: list<array<string, mixed>>} */
    private static function compile(): array
    {
        $rows = DB::table('search_boosts')->where('enabled', true)
            ->orderBy('id')->limit(self::MAX_RULES)
            ->get(['id', 'terms', 'product_ids', 'placement', 'match', 'updated_at']);

        $rules = [];
        $sig = [];

        foreach ($rows as $r) {
            $terms = self::decodeList($r->terms);
            $ids = array_values(array_unique(array_filter(array_map('intval', self::decodeList($r->product_ids)), fn ($i) => $i > 0)));
            $words = array_values(array_filter(array_map(fn ($t) => self::words((string) $t), $terms), fn ($w) => $w !== []));

            if ($words === [] || $ids === []) {
                continue;
            }

            $rules[] = [
                'id' => (int) $r->id,
                'words' => $words,
                'phrases' => array_values(array_map(fn ($w) => implode(' ', $w), $words)),
                'ids' => $ids,
                'placement' => in_array($r->placement, self::PLACEMENTS, true) ? $r->placement : 'mixed',
                'match' => in_array($r->match, self::MATCHES, true) ? $r->match : 'contains',
            ];
            $sig[] = $r->id.':'.$r->updated_at;
        }

        return ['v' => substr(md5('2|'.implode('|', $sig)), 0, 10), 'rules' => $rules];
    }

    /** @return list<mixed> */
    public static function decodeList(mixed $json): array
    {
        $v = is_string($json) ? json_decode($json, true) : $json;

        return is_array($v) ? array_values($v) : [];
    }
}
