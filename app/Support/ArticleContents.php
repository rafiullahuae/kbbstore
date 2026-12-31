<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

/**
 * "In this article": the contents panel of an article page, built from the
 * rendered body's own headings (the owner, 29 Dec 2026: "the side sticky
 * panel gone which had the titles links. bring it back for every blog and
 * onwards").
 *
 * The WordPress site drew a sticky table of contents beside every post; the
 * Laravel article page never had one. This builds it on the server, once per
 * request, from the HTML store/post.blade.php is about to print -- no script,
 * no request, nothing that measures the page.
 *
 * WHAT IT LISTS. The article's <h2> sections -- including the "Shop the
 * products" and "Frequently asked questions" h2s the SEO Desk appends. Not their
 * h3s: the FAQ is one h2 and an h3 per question, and listing those turns a tidy
 * panel into a second copy of the FAQ. But several posts imported from
 * WordPress are written in h3s (the live "biggest skincare mistakes" post is
 * eight h3s and no h2; "heartleaf extract" is three h3s then two h2s), and
 * WordPress's panel listed them. So an article with fewer than three h2s lists
 * its h2s AND h3s, in order, an h3 indented under the h2 before it. One rule,
 * no per-post setting, and every post on the live Journal with three or more
 * headings gets a panel.
 *
 * WHAT IT DOES TO THE BODY. Each listed heading gets an id so a link can land
 * on it: the id it already has is kept (an imported post's own anchors keep
 * working), otherwise one is slugged from its text and de-duplicated against
 * every id already in the body and the ids the page itself uses. Nothing else
 * in the body is touched -- the static WordPress "Table of Contents" tables some
 * imported posts carry stay exactly as they were.
 */
final class ArticleContents
{
    /** Fewer entries than this and the panel is noise: an article of two halves needs no map. */
    public const MIN_HEADINGS = 3;

    /** Settings key for the admin's on/off switch. Absent means ON (the owner asked for it). */
    public const SETTING = 'journal_contents_panel';

    /** Ids store/post.blade.php and the shared layout already use; a heading must not take one. */
    private const RESERVED = ['article', 'more', 'mgrid', 'content', 'main', 'kbb-toc'];

    private const HEADING = '/<(h[23])(\s[^>]*)?>(.*?)<\/\1\s*>/is';

    private const ID_ATTR = '/\sid\s*=\s*(["\'])(.*?)\1/i';

    /**
     * @return array{html: string, items: list<array{id: string, text: string, level: int}>}
     */
    public static function build(?string $html): array
    {
        $html = (string) $html;

        if ($html === '' || ! preg_match('/<h[23][\s>]/i', $html)) {
            return ['html' => $html, 'items' => []];
        }

        // h3s are listed only when the article has too few h2s to stand alone.
        $withH3 = preg_match_all('/<h2[\s>]/i', $html) < self::MIN_HEADINGS;

        $used = array_fill_keys(self::RESERVED, true);

        if (preg_match_all(self::ID_ATTR, $html, $m)) {
            foreach ($m[2] as $id) {
                $used[html_entity_decode($id, ENT_QUOTES | ENT_HTML5, 'UTF-8')] = true;
            }
        }

        $items = [];
        $n = 0;
        $seenH2 = false;

        $out = preg_replace_callback(self::HEADING, function (array $h) use (&$items, &$used, &$n, &$seenH2, $withH3) {
            $tag = strtolower($h[1]);

            if ($tag === 'h3' && ! $withH3) {
                return $h[0];
            }

            $attrs = (string) ($h[2] ?? '');
            $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($h[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

            if ($text === '') {
                return $h[0];
            }

            $n++;

            if (preg_match(self::ID_ATTR, $attrs, $own) && trim($own[2]) !== '') {
                $id = html_entity_decode($own[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $markup = $h[0];
            } else {
                $base = self::slug($text);
                $base = $base === '' ? 'section-'.$n : $base;
                $id = $base;

                for ($i = 2; isset($used[$id]); $i++) {
                    $id = $base.'-'.$i;
                }

                $used[$id] = true;
                $markup = '<'.$h[1].' id="'.e($id).'"'.$attrs.'>'.$h[3].'</'.$h[1].'>';
            }

            // An h3 before the first h2 has no section to sit under: it is top level.
            $items[] = ['id' => $id, 'text' => $text, 'level' => ($tag === 'h3' && $seenH2) ? 3 : 2];
            $seenH2 = $seenH2 || $tag === 'h2';

            return $markup;
        }, $html);

        return ['html' => is_string($out) ? $out : $html, 'items' => $items];
    }

    /**
     * The per-article half of "the title you are reading turns pink" (the owner,
     * 30 Dec 2026: "while scroll, these titles should also change their color
     * the same pink"). Pure CSS, no script: each listed heading is a view
     * timeline, and link N is lit from the moment heading N crosses the upper
     * third of the screen until heading N+1 does (post.blade.php holds the
     * generic half, inside @supports, so a browser without scroll-driven
     * animations keeps the panel exactly as it was).
     *
     * Everything printed is built from constants and from ids matched against
     * letters, digits, _ and - (any script, so /ar is lit too); an id outside
     * that (an imported heading's own id) leaves that entry unlit, never reaches the CSS.
     */
    public static function spyCss(array $items): string
    {
        $count = count($items);
        $names = [];
        $rules = [];

        foreach (array_values($items) as $i => $item) {
            $id = (string) ($item['id'] ?? '');

            if (preg_match('/^[\p{L}\p{N}_-]{1,120}$/u', $id) !== 1) {
                continue;
            }

            $names[$i] = '--kt'.$i;
            $rules[] = '.kbb-journal .abody [id="'.$id.'"]{view-timeline-name:--kt'.$i.'}';
        }

        if ($names === []) {
            return '';
        }

        foreach ($names as $i => $name) {
            // The next lit-able heading switches this one off; the last stays on.
            $next = null;
            for ($j = $i + 1; $j < $count; $j++) {
                if (isset($names[$j])) {
                    $next = $names[$j];
                    break;
                }
            }

            $sel = '.kbb-journal .kbb-toc li:nth-child('.($i + 1).')>a';
            $rules[] = $next === null
                ? $sel.'{animation-name:kbb-kt-a;animation-timeline:'.$name.'}'
                : $sel.'{animation-name:kbb-kt-a,kbb-kt-b;animation-timeline:'.$name.','.$next.'}';
        }

        // @property and @keyframes cannot be scoped to .kbb-journal, so they are
        // printed here, only on an article that has the panel, with names
        // nothing else on the shop uses.
        return "@property --kt-a{syntax:'<number>';inherits:false;initial-value:0}"
            ."@property --kt-b{syntax:'<number>';inherits:false;initial-value:0}"
            .'@keyframes kbb-kt-a{from{--kt-a:0}to{--kt-a:1}}@keyframes kbb-kt-b{from{--kt-b:0}to{--kt-b:1}}'
            .'@supports (animation-timeline:view()) and (timeline-scope:--a){.kbb-journal{timeline-scope:'
            .implode(',', $names).'}'.implode('', $rules).'}';
    }

    /** Whether the panel shows: the owner's switch is on and there are enough entries. */
    public static function shows(array $items, mixed $setting): bool
    {
        return self::enabled($setting) && count($items) >= self::MIN_HEADINGS;
    }

    /** The owner's switch. No row (null) is ON: he asked for the panel. */
    public static function enabled(mixed $setting): bool
    {
        return is_bool($setting)
            ? $setting
            : ! in_array(strtolower(trim((string) $setting)), ['0', 'false', 'off', 'no'], true);
    }

    /**
     * A URL-fragment-safe id: Latin text slugs as Str::slug does; Arabic (and
     * any other script) keeps its letters, so an /ar heading gets a readable
     * anchor rather than an empty one.
     */
    private static function slug(string $text): string
    {
        // Vowel marks (Arabic harakat, shadda, tanwin) dropped rather than read
        // as separators: "تسوّقي" is "تسوقي", not "تسو-قي".
        $s = (string) preg_replace('/\p{M}+/u', '', mb_strtolower($text, 'UTF-8'));
        $s = (string) preg_replace('/[^\p{L}\p{N}]+/u', '-', $s);
        $s = trim($s, '-');

        if ($s !== '' && preg_match('/^[\x00-\x7F]+$/', $s) !== 1) {
            return mb_substr($s, 0, 80, 'UTF-8');
        }

        return rtrim(Str::limit(Str::slug($text), 80, ''), '-');
    }
}
