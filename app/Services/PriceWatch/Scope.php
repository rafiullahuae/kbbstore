<?php

declare(strict_types=1);

namespace App\Services\PriceWatch;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What Prices Updates checks: every PUBLISHED product in any brand or category the owner picked (Prices Updates ->
 * Settings -> What to check). The owner: "allow me to add brands or category from our website to be in scan
 * process." A product in two picked categories, or in a picked brand AND a picked category, is checked once.
 * A product added to a picked brand later is in the next check with nothing to do; a brand taken off takes its
 * products out (their history stays).
 *
 * Every id is checked against the shop's own brands / categories tables before it is stored.
 */
final class Scope
{
    public const KINDS = ['brand', 'category'];

    public const MAX_ENTRIES = 60;

    /** @return array{brand: list<int>, category: list<int>} */
    public static function ids(): array
    {
        $out = ['brand' => [], 'category' => []];
        foreach (DB::table('price_watch_scope')->orderBy('id')->get(['kind', 'ref_id']) as $r) {
            if (isset($out[$r->kind])) {
                $out[$r->kind][] = (int) $r->ref_id;
            }
        }

        return $out;
    }

    /**
     * The product ids in scope as a SUBQUERY (no bindings per id, so a big category cannot overflow SQLite's
     * variable limit and the caller's query count does not grow with the catalogue).
     */
    public static function productQuery(?array $ids = null): Builder
    {
        $ids ??= self::ids();
        $brands = $ids['brand'] ?: [0];
        $cats = $ids['category'] ?: [0];

        return DB::table('products')->select('products.id')
            ->where('products.status', 'publish')
            ->where(function ($q) use ($brands, $cats) {
                $q->whereIn('products.brand_id', $brands)
                    ->orWhereIn('products.category_id', $cats)
                    ->orWhereIn('products.id', DB::table('category_product')->select('product_id')->whereIn('category_id', $cats));
            });
    }

    /** @return list<int> sorted, unique */
    public static function productIds(?array $ids = null): array
    {
        return array_map('intval', self::productQuery($ids)->orderBy('products.id')->distinct()->pluck('products.id')->all());
    }

    /**
     * Add and remove entries. Unknown kinds and ids that are not real brands / categories are REFUSED (the whole
     * call), not skipped -- a picker that sent one was tampered with or stale.
     *
     * @param  list<array{kind?: mixed, id?: mixed}>  $add
     * @param  list<array{kind?: mixed, id?: mixed}>  $remove
     * @return array{ok: bool, message?: string, added_products?: list<int>}
     */
    public static function change(array $add, array $remove): array
    {
        $norm = static function (array $rows): ?array {
            $out = [];
            foreach ($rows as $r) {
                $k = is_array($r) ? ($r['kind'] ?? null) : null;
                $id = is_array($r) ? filter_var($r['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
                if (! in_array($k, self::KINDS, true) || $id === false) {
                    return null;
                }
                $out[$k.':'.$id] = ['kind' => $k, 'id' => (int) $id];
            }

            return array_values($out);
        };
        $add = $norm($add);
        $remove = $norm($remove);
        if ($add === null || $remove === null || count($add) + count($remove) > self::MAX_ENTRIES) {
            return ['ok' => false, 'message' => 'That list could not be read.'];
        }
        foreach (['brand' => 'brands', 'category' => 'categories'] as $kind => $table) {
            $want = array_column(array_filter($add, fn ($r) => $r['kind'] === $kind), 'id');
            if ($want !== [] && DB::table($table)->whereIn('id', $want)->count() !== count($want)) {
                return ['ok' => false, 'message' => 'One of those '.($kind === 'brand' ? 'brands' : 'categories').' is not on the shop any more. Reload and pick again.'];
            }
        }

        $before = self::productIds();
        try {
        DB::transaction(function () use ($add, $remove) {
            foreach ($remove as $r) {
                DB::table('price_watch_scope')->where('kind', $r['kind'])->where('ref_id', $r['id'])->delete();
            }
            $now = now();
            foreach ($add as $r) {
                DB::table('price_watch_scope')->insertOrIgnore(['kind' => $r['kind'], 'ref_id' => $r['id'], 'created_at' => $now, 'updated_at' => $now]);
            }
            if (DB::table('price_watch_scope')->count() > self::MAX_ENTRIES) {
                throw new \RuntimeException('too many');
            }
        });
        } catch (\RuntimeException) {
            return ['ok' => false, 'message' => 'Up to '.self::MAX_ENTRIES.' brands and categories.'];
        }

        return ['ok' => true, 'added_products' => array_values(array_diff(self::productIds(), $before))];
    }

    /** @return array{brand: list<array{id:int,name:string}>, category: list<array{id:int,name:string}>} names for the chips */
    public static function named(?array $ids = null): array
    {
        $ids ??= self::ids();
        $name = fn (string $table, array $want) => $want === [] ? [] : DB::table($table)->whereIn('id', $want)->orderBy('name')->get(['id', 'name'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'name' => (string) $r->name])->all();

        return ['brand' => $name('brands', $ids['brand']), 'category' => $name('categories', $ids['category'])];
    }

    /**
     * The picker's search: brands and categories by name, 20 at most. A LIKE with the user's wildcards escaped.
     *
     * @return list<array{kind: string, id: int, name: string, picked: bool}>
     */
    public static function search(string $q): array
    {
        $q = trim(mb_substr($q, 0, 60));
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q).'%';
        $ids = self::ids();
        $out = [];
        foreach (['brand' => 'brands', 'category' => 'categories'] as $kind => $table) {
            $rows = DB::table($table)->when($q !== '', fn ($w) => $w->whereRaw("name LIKE ? ESCAPE '!'", [$like]))
                ->orderBy('name')->orderBy('id')->limit(20)->get(['id', 'name']);
            foreach ($rows as $r) {
                $out[] = ['kind' => $kind, 'id' => (int) $r->id, 'name' => (string) $r->name, 'picked' => in_array((int) $r->id, $ids[$kind], true)];
            }
        }

        return $out;
    }
}
