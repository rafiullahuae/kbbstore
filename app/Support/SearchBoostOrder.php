<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The results page's half of a Custom Search rule's placement (Store -> Site
 * Search -> Custom Search). "first" puts the owner's products ahead of what the
 * search found, in the order he set; "after" puts them behind it; "mixed"
 * leaves the page's own order, which interleaves them with the rest. One ORDER
 * BY key, prepended; ids are bound, never interpolated.
 */
final class SearchBoostOrder
{
    /** @param array{ids: list<int>, placement: string}|null $boost */
    public static function apply($query, ?array $boost): void
    {
        if ($boost === null || $boost['ids'] === [] || ! in_array($boost['placement'], ['first', 'after'], true)) {
            return;
        }

        $ids = array_slice(array_values(array_map('intval', $boost['ids'])), 0, 200);
        $cases = '';
        $bind = [];

        foreach ($ids as $pos => $id) {
            $cases .= ' when ? then ?';
            array_push($bind, $id, $boost['placement'] === 'first' ? $pos : $pos + 1);
        }

        $else = $boost['placement'] === 'first' ? count($ids) : 0;
        $bind[] = $else;

        $query->orderByRaw('case products.id'.$cases.' else ? end', $bind);
    }
}
