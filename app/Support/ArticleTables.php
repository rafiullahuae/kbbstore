<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Article tables that read on a phone (the owner, 31 Dec 2026: "i need these
 * proper table, with slightly table rows, all left align, also must fit in
 * mobile screens too").
 *
 * A four-column comparison does not fit 390px. post.blade.php turns each row
 * into a small card on a phone, and each card line needs its column's name.
 * This copies the header text onto every body cell as data-label, once, on the
 * server: no script. A table is labelled only when it is simple enough to do it
 * right (a <thead> with plain <th> cells, no colspan or rowspan anywhere);
 * otherwise it is left as written and the stylesheet lets it scroll sideways
 * inside its own box instead of widening the page.
 */
final class ArticleTables
{
    public const MARK = 'data-kbb-cards';

    public static function label(string $html): string
    {
        if (stripos($html, '<table') === false) {
            return $html;
        }

        $out = preg_replace_callback('~<table\b([^>]*)>(.*?)</table>~is', function (array $t): string {
            [$whole, $attrs, $inner] = $t;

            if (stripos($inner, 'colspan') !== false || stripos($inner, 'rowspan') !== false || stripos($attrs, self::MARK) !== false
                || preg_match('~<thead\b[^>]*>(.*?)</thead>~is', $inner, $head) !== 1) {
                return $whole;
            }

            preg_match_all('~<th\b[^>]*>(.*?)</th>~is', $head[1], $ths);
            $labels = array_map(
                fn (string $h) => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($h), ENT_QUOTES | ENT_HTML5, 'UTF-8'))),
                $ths[1]
            );

            if (count($labels) < 2) {
                return $whole;
            }

            $body = preg_replace_callback('~<tbody\b[^>]*>.*?</tbody>~is', function (array $b) use ($labels): string {
                return (string) preg_replace_callback('~<tr\b[^>]*>.*?</tr>~is', function (array $r) use ($labels): string {
                    $i = 0;

                    return (string) preg_replace_callback('~<td\b([^>]*)>~i', function (array $c) use ($labels, &$i): string {
                        $label = $labels[$i++] ?? '';

                        if ($label === '' || stripos($c[1], 'data-label') !== false) {
                            return $c[0];
                        }

                        return '<td data-label="'.e($label).'"'.$c[1].'>';
                    }, $r[0]);
                }, $b[0]);
            }, $inner);

            return is_string($body) ? '<table '.self::MARK.$attrs.'>'.$body.'</table>' : $whole;
        }, $html);

        return is_string($out) ? $out : $html;
    }
}
