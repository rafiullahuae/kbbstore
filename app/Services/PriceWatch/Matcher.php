<?php

declare(strict_types=1);

namespace App\Services\PriceWatch;

/**
 * Decides whether a page on another site is OUR product -- the same item, type, size and variant -- before it is
 * ever suggested. One rule for all four sites (Chemist Warehouse and Aster from the server, Noon and Amazon from
 * the Mac).
 *
 * Why it is this strict (15 Dec 2026): "Abib - Collagen Eye Patch Jericho Rose Jelly" was suggested Chemist
 * Warehouse's "Abib Face Mask Collagen Gel Jericho Rose Jelly 35ml" -- four of six name words agreed and the old
 * word count stopped there. A suggestion that is wrong costs a buying decision; a missed one costs a "+ Link".
 * So every check below can only refuse:
 *
 *   brand     the title must begin with the product's brand
 *   type      eye patch / mask / pad / toner / serum / cream ... must be the same kinds, both ways
 *   area      eye / lip / body / hand / hair / scalp / sun / day / night must be the same both ways
 *   size      ml, g and piece counts (60 pcs = 30 pairs) read from our name, or our description's "Size:" line;
 *             the page must state a size of the same kind and every stated one must be equal
 *   variant   numbers and codes in the name (No.9, shade 21, 10%, SPF50) must be on the page; a code only the
 *             page has (another shade, another number) refuses, except an SPF or a % our name leaves out
 *   set       a set / kit / duo / bundle / pack of 2 / refill / mini is only ever matched with the same
 *   words     every meaningful word of our name is in the title and every meaningful word of the title is in
 *             our name -- only marketing filler ("hydrating", "soothing", "daily") may differ. "Sheet Mask
 *             Heartleaf Fit" is not "Sheet Mask Jericho Rose Fit", though four words of five agree.
 *
 * The title is cut at its first " - ", " | ", "," or "(" after the brand, so a Noon or Amazon marketing tail
 * ("... - Soothing Toner for Sensitive Skin, Korean Skincare") neither helps nor hurts. Sizes are read from the
 * whole title, since that tail is often where they are.
 */
final class Matcher
{
    /** Filler a seller adds or drops without it being another product. */
    private const SOFT = ['hydrating', 'moisturizing', 'moisturising', 'soothing', 'gentle', 'daily', 'vegan', 'natural',
        'organic', 'original', 'beauty', 'care', 'cosmetic', 'cosmetics', 'women', 'men', 'unisex', 'authentic', 'genuine',
        'best', 'premium', 'deep', 'ultra', 'super', 'formula', 'product', 'skincare', 'exfoliating'];

    /** word => kind of product */
    private const TYPES = [
        'mask' => 'mask', 'masque' => 'mask', 'maskpack' => 'mask', 'patch' => 'patch', 'pad' => 'pad',
        'toner' => 'toner', 'essence' => 'essence', 'serum' => 'serum', 'ampoule' => 'ampoule', 'ampule' => 'ampoule',
        'cream' => 'cream', 'creme' => 'cream', 'moisturizer' => 'cream', 'moisturiser' => 'cream', 'lotion' => 'lotion',
        'emulsion' => 'emulsion', 'gel' => 'gel', 'cleanser' => 'cleanser', 'cleansing' => 'cleanser', 'wash' => 'cleanser',
        'foam' => 'cleanser', 'oil' => 'oil', 'balm' => 'balm', 'mist' => 'mist', 'spray' => 'mist', 'stick' => 'stick',
        'sunstick' => 'stick', 'shampoo' => 'shampoo', 'conditioner' => 'conditioner', 'scrub' => 'scrub',
        'peel' => 'peel', 'peeling' => 'peel', 'exfoliator' => 'peel', 'powder' => 'powder', 'tint' => 'tint',
        'lipstick' => 'lipstick', 'gloss' => 'gloss', 'soap' => 'soap', 'bar' => 'bar', 'capsule' => 'capsule',
        'cushion' => 'cushion', 'foundation' => 'foundation', 'primer' => 'primer', 'concealer' => 'concealer',
        'mascara' => 'mascara', 'liner' => 'liner', 'treatment' => 'treatment', 'tonic' => 'tonic',
    ];

    /** word => where it is used */
    private const AREAS = [
        'eye' => 'eye', 'undereye' => 'eye', 'lip' => 'lip', 'hand' => 'hand', 'body' => 'body', 'foot' => 'foot',
        'feet' => 'foot', 'hair' => 'hair', 'scalp' => 'scalp', 'nail' => 'nail', 'sun' => 'sun', 'sunscreen' => 'sun',
        'sunblock' => 'sun', 'sunstick' => 'sun', 'day' => 'day', 'night' => 'night', 'sleeping' => 'night',
    ];

    /** words that make it a different item from the single full-size product */
    private const FLAGS = [
        'set' => 'set', 'kit' => 'set', 'duo' => 'set', 'trio' => 'set', 'bundle' => 'set', 'gift' => 'set',
        'collection' => 'set', 'twin' => 'set', 'refill' => 'refill', 'mini' => 'mini', 'travel' => 'mini',
        'trial' => 'mini', 'sample' => 'mini',
    ];

    private const STOP = ['the', 'and', 'for', 'with', 'from', 'new', 'korean', 'korea', 'kbeauty', 'skincare', 'pcs',
        'piece', 'pair', 'sheet', 'count', 'ea', 'all', 'type', 'skin', 'face', 'facial', 'ver', 'version', 'size', 'pack', 'net', 'wt'];

    /**
     * What we know about OUR product.
     *
     * @return array<string, mixed>
     */
    public static function product(string $brand, string $name, ?string $description = null): array
    {
        $s = self::spec($brand, $name, false);
        if ($s['vol'] === [] && $s['cnt'] === [] && $description !== null && $description !== '') {
            $text = html_entity_decode(strip_tags(str_ireplace(['<br>', '<br/>', '<br />', '</p>', '</li>'], "\n", $description)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $text = preg_replace('/[\x{00A0}\x{2007}\x{202F}]/u', ' ', $text) ?? $text;
            if (preg_match('/\bsize\s*[:\-]\s*([^\n\r;]{1,60})/iu', $text, $m)) {
                $hint = self::spec('', $m[1], false);
                $s['vol'] = $hint['vol'];
                $s['cnt'] = $hint['cnt'];
            }
        }

        return $s;
    }

    /**
     * Null when the page is not our product; otherwise how well the names agree (0.8..1.0).
     *
     * @param  array<string, mixed>  $ours  from product()
     */
    public static function score(string $brand, array $ours, string $title): ?float
    {
        $b = self::squash($brand);
        $title = trim(preg_replace('/\s+/u', ' ', $title) ?? '');
        if ($b === '' || $title === '' || mb_strlen($title) > 400 || ! str_starts_with(self::squash($title), $b)) {
            return null;
        }
        $page = self::spec($brand, $title, true);

        if ($ours['types'] !== $page['types'] || $ours['areas'] !== $page['areas'] || $ours['flags'] !== $page['flags']) {
            return null;
        }
        if (! self::sizesAgree($ours, $page)) {
            return null;
        }
        foreach ($ours['codes'] as $c) {
            if (! in_array($c, $page['codes'], true)) {
                return null;
            }
        }
        foreach ($page['codes'] as $c) {
            if (! in_array($c, $ours['codes'], true) && ! str_starts_with($c, 'spf') && ! str_ends_with($c, '%')) {
                return null;
            }
        }
        if ($ours['words'] === [] || $page['words'] === []) {
            return null;
        }
        if (self::unmatched($ours['words'], $page['words']) !== [] || self::unmatched($page['words'], $ours['words']) !== []) {
            return null;
        }
        $common = count(array_intersect($ours['words'], $page['words']));

        return round($common / max(count($ours['words']), count($page['words'])), 4);
    }

    /**
     * An exact match, the only kind the system may confirm by itself (Learning): every meaningful word on both sides
     * (score 1.0), and our size is known -- score() has then already required the page to carry the same size.
     *
     * @param  array<string, mixed>  $ours  from product()
     */
    public static function sure(string $brand, array $ours, string $title): bool
    {
        return ($ours['vol'] !== [] || $ours['cnt'] !== []) && self::score($brand, $ours, $title) === 1.0;
    }

    /**
     * The meaningful words of $a that $b does not have, allowing for a word written apart on one side
     * ("heartleaf" / "heart leaf", "sunstick" / "sun stick").
     *
     * @param  list<string>  $a
     * @param  list<string>  $b
     * @return list<string>
     */
    private static function unmatched(array $a, array $b): array
    {
        $joined = implode('', $b);
        $out = [];
        foreach ($a as $w) {
            if (in_array($w, $b, true) || in_array($w, self::SOFT, true) || (strlen($w) >= 6 && str_contains($joined, $w))) {
                continue;
            }
            foreach ($b as $bw) { // the half of a word the other side writes joined up
                if (strlen($bw) >= 6 && strlen($bw) > strlen($w) && (str_starts_with($bw, $w) || str_ends_with($bw, $w))) {
                    continue 2;
                }
            }
            $out[] = $w;
        }

        return $out;
    }

    /**
     * The best acceptable candidate, or null. Candidates whose id the owner already called wrong are skipped.
     *
     * @param  array<string, mixed>  $ours
     * @param  list<array{url: string, external_id: string, title: string}>  $cands
     * @param  list<string>  $skip
     * @return array{url: string, external_id: string, title: string}|null
     */
    public static function best(string $brand, array $ours, array $cands, array $skip = []): ?array
    {
        $best = null;
        $bestScore = 0.0;
        foreach ($cands as $c) {
            if (in_array($c['external_id'], $skip, true)) {
                continue;
            }
            $s = self::score($brand, $ours, $c['title']);
            if ($s !== null && $s > $bestScore) {
                [$best, $bestScore] = [$c, $s];
            }
        }

        return $best;
    }

    /** @return array<string, mixed> */
    private static function spec(string $brand, string $text, bool $isPage): array
    {
        $full = self::normalise($text);
        $head = $full;
        if ($brand !== '') {
            $head = preg_replace('/^\s*'.preg_quote(self::normalise($brand), '/').'\s*[-:]?\s*/u', '', $head) ?? $head;
        }
        if ($isPage) {
            // a search card runs its promotion into the name: "... Pump 50ml  50 Extra 15% cashback"
            $head = preg_replace('/\s(?:\d+\s*)?(?:extra\s|\d+%\s*cashback|cashback|free delivery|express\b|best\s?seller|only \d+ left|selling out|sponsored).*$/u', '', $head) ?? $head;
            $head = preg_split('/\s[-|]\s|,|\(|\[|\s(?:with|for)\s/u', $head)[0] ?? $head;
        }

        [$vol, $cnt] = self::sizes($isPage ? (preg_replace('/\s(?:\d+\s*)?(?:extra\s|\d+%\s*cashback|cashback).*$/u', '', $full) ?? $full) : $head);
        $plain = self::stripSizes($head);

        $codes = [];
        foreach (preg_split('/\s+/u', $plain) ?: [] as $t) {
            $t = trim($t, ".-/'+");
            if ($t !== '' && preg_match('/\d/', $t)) {
                $codes[] = $t;
            }
        }

        $words = [];
        $types = [];
        $areas = [];
        $flags = [];
        foreach (preg_split('/[^a-z0-9%]+/u', $plain) ?: [] as $t) {
            if ($t === '' || preg_match('/\d/', $t)) {
                continue;
            }
            $t = self::singular($t);
            if (isset(self::TYPES[$t])) {
                $types[self::TYPES[$t]] = true;
            }
            if (isset(self::AREAS[$t])) {
                $areas[self::AREAS[$t]] = true;
            }
            if (isset(self::FLAGS[$t])) {
                $flags[self::FLAGS[$t]] = true;
            }
            if (strlen($t) >= 3 && ! in_array($t, self::STOP, true)) {
                $words[$t] = true;
            }
        }
        if (preg_match('/\b(?:pack of|set of)\s*\d+|\b\d+\s*x\s*\d|\bx\s*[2-9]\b|\b[2-9]\s*(?:pack|pk)\b/u', $head)) {
            $flags['set'] = true;
        }
        foreach ([&$types, &$areas, &$flags] as &$set) {
            ksort($set);
            $set = array_keys($set);
        }
        unset($set);

        return ['words' => array_keys($words), 'types' => $types, 'areas' => $areas, 'flags' => $flags,
            'codes' => array_values(array_unique($codes)), 'vol' => $vol, 'cnt' => $cnt];
    }

    /** @return array{0: list<string>, 1: list<string>}  ["35ml", "50g"], ["60pc"] */
    private static function sizes(string $s): array
    {
        $vol = [];
        $cnt = [];
        preg_match_all('/(\d+(?:\.\d+)?)\s*(ml|l|g|gm|gr|grams?|kg)(?![a-z])/u', $s, $m, PREG_SET_ORDER);
        foreach ($m as $x) {
            $n = (float) $x[1];
            $u = $x[2];
            [$n, $u] = match (true) {
                $u === 'l' => [$n * 1000, 'ml'],
                $u === 'kg' => [$n * 1000, 'g'],
                $u === 'ml' => [$n, 'ml'],
                default => [$n, 'g'],
            };
            if ($n > 0 && $n < 100000) {
                $vol[] = rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.').$u;
            }
        }
        preg_match_all("/(\d+)\s*(?:'?s|pcs?|pieces?|patch(?:es)?|pads?|sheets?|pairs?|ea|sticks?|counts?|ct|capsules?|masks?)(?![a-z])/u", $s, $m, PREG_SET_ORDER);
        foreach ($m as $x) {
            $n = (int) $x[1] * (str_starts_with(ltrim(substr($x[0], strlen($x[1]))), 'pair') ? 2 : 1);
            if ($n > 0 && $n < 10000) {
                $cnt[] = $n.'pc';
            }
        }
        $vol = array_values(array_unique($vol));
        $cnt = array_values(array_unique($cnt));
        sort($vol);
        sort($cnt);

        return [$vol, $cnt];
    }

    /** Sizes removed, the unit WORD of a count kept ("60 patches" -> "patches"), so the kind of product survives. */
    private static function stripSizes(string $s): string
    {
        $s = preg_replace('/(\d+(?:\.\d+)?)\s*(ml|l|g|gm|gr|grams?|kg|fl\s*oz|oz)(?![a-z])/u', ' ', $s) ?? $s;
        $s = preg_replace("/(\d+)\s*('?s|pcs?|pieces?|patch(?:es)?|pads?|sheets?|pairs?|ea|sticks?|counts?|ct|capsules?|masks?)(?![a-z])/u", ' $2', $s) ?? $s;
        $s = preg_replace('/\b(?:pack of|set of)\s*\d+/u', ' ', $s) ?? $s;

        return preg_replace('/\s+/u', ' ', $s) ?? $s;
    }

    /** @param array<string, mixed> $a  @param array<string, mixed> $b */
    private static function sizesAgree(array $a, array $b): bool
    {
        if ($a['vol'] === [] && $a['cnt'] === []) {
            return true; // we do not know our size: the words, type and variant have to carry it
        }
        $shared = false;
        foreach (['vol', 'cnt'] as $k) {
            if ($a[$k] !== [] && $b[$k] !== []) {
                if (array_intersect($a[$k], $b[$k]) === [] || array_diff($b[$k], $a[$k]) !== []) {
                    return false;
                }
                $shared = true;
            }
        }

        return $shared;
    }

    private static function normalise(string $s): string
    {
        $s = mb_strtolower(html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $s = preg_replace('/[\x{00A0}\x{2007}\x{202F}\x{200B}]/u', ' ', $s) ?? $s;   // non-breaking spaces from the editor
        $s = preg_replace("/\bpack\s+of\s+(\d+)\s*'?\s?s\b/u", '$1 pcs', $s) ?? $s;     // "Pack of 60's" is 60 pieces, not a multipack
        $s = str_replace(['–', '—', '’', '&', '＋'], ['-', '-', "'", ' and ', '+'], $s);
        $s = preg_replace('/(\d),(\d)/u', '$1.$2', $s) ?? $s;
        $s = preg_replace('/\bno\.?\s*(\d+)/u', 'no$1', $s) ?? $s;                 // No. 9 -> no9
        $s = preg_replace('/\bspf\s*(\d+)\+?/u', 'spf$1', $s) ?? $s;               // SPF 50+ -> spf50
        $s = preg_replace('/(\d+(?:\.\d+)?)\s*%/u', '$1%', $s) ?? $s;               // 10 % -> 10%
        $s = preg_replace('/\bvit(?:amin|a)?\s*-?\s*([a-z]\d?)\b/u', 'vita$1', $s) ?? $s; // Vitamin C / Vita-C -> vitac
        $s = preg_replace('/\bunder\s*-?\s*eye/u', 'undereye', $s) ?? $s;
        $s = preg_replace('/\bpa\s*\++/u', ' ', $s) ?? $s;                          // PA++++ says nothing about the item
        $s = preg_replace('/\bfl\.?\s*oz\b/u', 'floz', $s) ?? $s;

        return trim(preg_replace('/\s+/u', ' ', $s) ?? $s);
    }

    private static function singular(string $t): string
    {
        if (strlen($t) > 4 && preg_match('/(ch|sh|x|ss)es$/', $t)) {
            return substr($t, 0, -2);
        }
        if (strlen($t) > 3 && str_ends_with($t, 's') && ! str_ends_with($t, 'ss') && ! str_ends_with($t, 'us')) {
            return substr($t, 0, -1);
        }

        return $t;
    }

    private static function squash(string $s): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower($s)) ?? '';
    }
}
