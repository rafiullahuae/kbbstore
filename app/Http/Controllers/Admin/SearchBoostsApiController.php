<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\SearchBoosts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Store -> Site Search -> Custom Search (routes/search-boosts-admin.php,
 * capability search.boosts). Every write validates against the catalogue,
 * stores only what it checked, and flushes the storefront's compiled rules so
 * the next search reads the change.
 *
 * The screen's own cost is flat: the list is one statement for the rules, one
 * for every product they name, and one grouped read of the last 30 days'
 * searches, however many rules there are.
 */
final class SearchBoostsApiController extends Controller
{
    private const PRODUCT_COLUMNS = ['id', 'name', 'slug', 'brand_id', 'image', 'price', 'sale_price', 'status', 'is_visible', 'stock_status'];

    public function index(): JsonResponse
    {
        $rows = DB::table('search_boosts')->orderByDesc('id')->limit(SearchBoosts::MAX_RULES)->get();
        $allIds = [];
        foreach ($rows as $r) {
            foreach (SearchBoosts::decodeList($r->product_ids) as $id) {
                $allIds[(int) $id] = true;
            }
        }

        $products = $this->productCards(array_keys($allIds));
        $searches = $this->recentSearches();

        $rules = $rows->map(function ($r) use ($products, $searches) {
            $terms = array_values(array_map('strval', SearchBoosts::decodeList($r->terms)));
            $ids = array_values(array_map('intval', SearchBoosts::decodeList($r->product_ids)));
            $hits = 0;
            foreach ($searches as $s) {
                if (SearchBoosts::firedLength(SearchBoosts::words($s->term), array_map([SearchBoosts::class, 'words'], $terms), (string) $r->match) > 0) {
                    $hits += (int) $s->hits;
                }
            }

            return [
                'id' => (int) $r->id,
                'name' => (string) ($r->name ?? ''),
                'terms' => $terms,
                'products' => array_values(array_map(fn ($id) => $products[$id] ?? ['id' => $id, 'missing' => true], $ids)),
                'placement' => (string) $r->placement,
                'match' => (string) $r->match,
                'enabled' => (bool) $r->enabled,
                'searches_30d' => $hits,
                'updated_at' => (string) $r->updated_at,
            ];
        })->all();

        return response()->json([
            'rules' => $rules,
            'suggestions' => $this->suggestions($searches, $rules),
            'limits' => ['terms' => SearchBoosts::MAX_TERMS, 'products' => SearchBoosts::MAX_PRODUCTS],
        ]);
    }

    /** The picker: visible and draft products by name, brand or SKU, at most 20. */
    public function products(Request $request): JsonResponse
    {
        $q = SearchBoosts::clean((string) $request->query('q', ''));

        if (mb_strlen($q) < 2) {
            return response()->json(['products' => []]);
        }

        $query = Product::query()->select(array_map(fn ($c) => 'products.'.$c, self::PRODUCT_COLUMNS))
            ->leftJoin('brands', 'products.brand_id', '=', 'brands.id')
            ->where('products.status', 'publish');

        foreach (preg_split('/\s+/u', $q) as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $query->where(fn ($w) => $w->where('products.name', 'like', $like)
                ->orWhere('brands.name', 'like', $like)->orWhere('products.sku', 'like', $like));
        }

        $found = $query->with('brand:id,name')->orderByDesc('products.total_sales')->orderByDesc('products.id')->limit(20)->get();

        return response()->json(['products' => $found->map(fn (Product $p) => $this->card($p))->values()->all()]);
    }

    public function store(Request $request): JsonResponse
    {
        if (DB::table('search_boosts')->count() >= SearchBoosts::MAX_RULES) {
            return response()->json(['ok' => false, 'error' => 'You have reached '.SearchBoosts::MAX_RULES.' rules.'], 422);
        }

        [$data, $error] = $this->validated($request, null);
        if ($error !== null) {
            return response()->json(['ok' => false, 'error' => $error], 422);
        }

        $id = DB::table('search_boosts')->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
        SearchBoosts::flush();

        return response()->json(['ok' => true, 'id' => $id]);
    }

    public function update(Request $request, int $boost): JsonResponse
    {
        if (! DB::table('search_boosts')->where('id', $boost)->exists()) {
            return response()->json(['ok' => false, 'error' => 'That rule no longer exists.'], 404);
        }

        [$data, $error] = $this->validated($request, $boost);
        if ($error !== null) {
            return response()->json(['ok' => false, 'error' => $error], 422);
        }

        DB::table('search_boosts')->where('id', $boost)->update($data + ['updated_at' => now()]);
        SearchBoosts::flush();

        return response()->json(['ok' => true, 'id' => $boost]);
    }

    public function toggle(Request $request, int $boost): JsonResponse
    {
        $n = DB::table('search_boosts')->where('id', $boost)
            ->update(['enabled' => $request->boolean('enabled'), 'updated_at' => now()]);
        SearchBoosts::flush();

        return response()->json(['ok' => $n > 0], $n > 0 ? 200 : 404);
    }

    public function destroy(int $boost): JsonResponse
    {
        $n = DB::table('search_boosts')->where('id', $boost)->delete();
        SearchBoosts::flush();

        return response()->json(['ok' => $n > 0], $n > 0 ? 200 : 404);
    }

    /**
     * "Try a search": which rules fire on a query and what the shopper's
     * suggestion panel then lists, from the real storefront endpoint.
     */
    public function preview(Request $request): JsonResponse
    {
        $q = SearchBoosts::clean((string) $request->query('q', ''));

        if ($q === '') {
            return response()->json(['query' => '', 'rules' => [], 'products' => []]);
        }

        $boost = SearchBoosts::forQuery($q);
        $added = array_flip($boost['ids'] ?? []);
        $sub = Request::create('/api/search', 'GET', ['q' => $q]);
        $payload = app(\App\Http\Controllers\Store\SearchController::class)->suggest($sub)->getData(true);

        $items = [];
        foreach ($payload['groups'] ?? [] as $g) {
            if (($g['key'] ?? null) === 'products') {
                $items = $g['items'];
            }
        }

        $urls = [];
        if ($added !== []) {
            foreach (Product::query()->whereIn('id', array_keys($added))->get(['id', 'slug']) as $p) {
                $urls[$p->url()] = true;
            }
        }

        return response()->json([
            'query' => $q,
            'rules' => $boost['rules'] ?? [],
            'placement' => $boost['placement'] ?? null,
            'products' => array_map(fn ($i) => [
                'label' => (string) ($i['label'] ?? ''), 'meta' => (string) ($i['meta'] ?? ''),
                'price' => (string) ($i['price'] ?? ''), 'image' => $i['image'] ?? null,
                'added' => isset($urls[$i['url'] ?? '']),
            ], $items),
        ]);
    }

    /** @return array{0: array<string, mixed>, 1: ?string} */
    private function validated(Request $request, ?int $self): array
    {
        $terms = [];
        foreach ((array) $request->input('terms', []) as $t) {
            $c = SearchBoosts::clean(is_scalar($t) ? (string) $t : '');
            if ($c !== '' && SearchBoosts::words($c) !== [] && ! in_array(mb_strtolower($c), array_map('mb_strtolower', $terms), true)) {
                $terms[] = $c;
            }
        }

        if ($terms === []) {
            return [[], 'Add at least one search phrase.'];
        }
        if (count($terms) > SearchBoosts::MAX_TERMS) {
            return [[], 'At most '.SearchBoosts::MAX_TERMS.' phrases per rule.'];
        }

        $ids = [];
        foreach ((array) $request->input('product_ids', []) as $id) {
            $id = (int) $id;
            if ($id > 0 && ! in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        if ($ids === []) {
            return [[], 'Pick at least one product.'];
        }
        if (count($ids) > SearchBoosts::MAX_PRODUCTS) {
            return [[], 'At most '.SearchBoosts::MAX_PRODUCTS.' products per rule.'];
        }

        $real = Product::query()->whereIn('id', $ids)->pluck('id')->map(fn ($i) => (int) $i)->all();
        $ids = array_values(array_filter($ids, fn ($i) => in_array($i, $real, true)));

        if ($ids === []) {
            return [[], 'None of those products exist any more.'];
        }

        $placement = (string) $request->input('placement', 'mixed');
        $match = (string) $request->input('match', 'contains');

        return [[
            'name' => mb_substr(trim(strip_tags((string) $request->input('name', ''))), 0, 80) ?: null,
            'terms' => json_encode($terms, JSON_UNESCAPED_UNICODE),
            'product_ids' => json_encode($ids),
            'placement' => in_array($placement, SearchBoosts::PLACEMENTS, true) ? $placement : 'mixed',
            'match' => in_array($match, SearchBoosts::MATCHES, true) ? $match : 'contains',
            'enabled' => $request->has('enabled') ? $request->boolean('enabled') : true,
        ], null];
    }

    /** @return array<int, array<string, mixed>> */
    private function productCards(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Product::query()->select(self::PRODUCT_COLUMNS)->with('brand:id,name')
            ->whereIn('id', $ids)->get()
            ->mapWithKeys(fn (Product $p) => [(int) $p->id => $this->card($p)])->all();
    }

    private function card(Product $p): array
    {
        return [
            'id' => (int) $p->id,
            'name' => (string) $p->name,
            'brand' => (string) ($p->brand?->name ?? ''),
            'image' => $p->image ? \App\Support\ImageVariants::variantUrl((string) $p->image, 200) : null,
            'price' => \App\Support\Money::plain((int) ($p->sale_price ?: $p->price)),
            'live' => $p->status === 'publish' && (bool) $p->is_visible,
            'in_stock' => $p->stock_status !== 'outofstock',
        ];
    }

    /** The last 30 days' searches, summed by term: one grouped read. */
    private function recentSearches(): \Illuminate\Support\Collection
    {
        try {
            return DB::table('search_terms')->where('day', '>=', now()->subDays(30)->toDateString())
                ->selectRaw('term, sum(hits) as hits, max(results) as results')
                ->groupBy('term')->orderByDesc('hits')->limit(1500)->get();
        } catch (\Throwable) {
            return collect();
        }
    }

    /**
     * Searches worth a rule: searched at least twice in 30 days, finding at
     * most three products, and not already covered by a rule.
     */
    private function suggestions(\Illuminate\Support\Collection $searches, array $rules): array
    {
        $phrases = [];
        foreach ($rules as $r) {
            foreach ($r['terms'] as $t) {
                $phrases[] = SearchBoosts::words($t);
            }
        }

        $out = [];
        foreach ($searches as $s) {
            if ((int) $s->hits < 2 || (int) $s->results > 3) {
                continue;
            }
            if ($phrases !== [] && SearchBoosts::firedLength(SearchBoosts::words($s->term), $phrases) > 0) {
                continue;
            }
            $out[] = ['term' => (string) $s->term, 'searches' => (int) $s->hits, 'results' => (int) $s->results];
            if (count($out) >= 12) {
                break;
            }
        }

        return $out;
    }
}
