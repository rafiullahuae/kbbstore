<?php

declare(strict_types=1);

namespace App\Http\Controllers\PriceRunner;

use App\Http\Controllers\Controller;
use App\Services\PriceWatch\CheckRunner;
use App\Services\PriceWatch\Mailer;
use App\Services\PriceWatch\Platforms;
use App\Services\PriceWatch\Learning;
use App\Services\PriceWatch\Report;
use App\Services\PriceWatch\RunnerAuth;
use App\Services\PriceWatch\Scanners;
use App\Services\PriceWatch\Scope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The Mac runner's three calls (routes/price-runner.php). Signed (RunnerAuth); no session, no cookie.
 *
 *   POST wanted   -> {run: bool}: the Mac asks once a minute; true after Start, a schedule or newly added products
 *   POST start    -> a new check (trigger 'runner') and the Noon / Amazon links of every watched product
 *   POST results  -> up to 50 observations for that check; the seller rule and the link host are decided HERE,
 *                    from the seller's name, never from anything the Mac says about eligibility
 *   POST finish   -> the check is done; the change email follows
 *
 * Strict schema: an unknown platform, a product not being watched, a price that is not a whole number of fils
 * in range, or a field of the wrong type refuses the whole batch with 422.
 */
final class RunnerController extends Controller
{
    private const MAX_BATCH = 50;

    /** Products searched on a site per run, and how long a search that found nothing is not repeated. */
    private const MAX_SEARCH = 80;

    /**
     * The Mac's once-a-minute question: is there Noon / Amazon work? It answers one flag and remembers when the Mac
     * last asked (the screens show "your Mac, last seen ..."). Signed like every other call; nothing else is read
     * or written, so a minute's poll costs one settings read and one small query.
     */
    public function wanted(Request $r): JsonResponse
    {
        if (! RunnerAuth::verify($r)) {
            return $this->denied();
        }
        Cache::put(CheckRunner::MAC_SEEN, now()->getTimestamp(), now()->addDays(60));

        return response()->json(['run' => CheckRunner::macShouldRun()]);
    }

    public function start(Request $r): JsonResponse
    {
        if (! RunnerAuth::verify($r)) {
            return $this->denied();
        }
        DB::table('price_watch_checks')->where('trigger', 'runner')->whereIn('status', ['queued', 'running'])
            ->where('heartbeat_at', '<', now()->subMinutes(CheckRunner::STALL_MINUTES * 6))
            ->update(['status' => 'failed', 'error' => 'The Mac stopped answering.', 'finished_at' => now(), 'updated_at' => now()]);

        $ids = Scope::productIds();
        $links = DB::table('price_watch_links')->whereIn('product_id', $ids ?: [0])->whereIn('platform', Platforms::runnerKeys())
            ->orderBy('product_id')->get(['product_id', 'platform', 'url']);
        $search = $this->searchList($ids, $links);
        $now = now();
        // every search and every page read is one step of the progress bar
        $id = DB::table('price_watch_checks')->insertGetId(['trigger' => 'runner', 'status' => 'running', 'total' => count($links) + count($search),
            'processed' => 0, 'started_at' => $now, 'heartbeat_at' => $now, 'created_at' => $now, 'updated_at' => $now]);

        return response()->json(['check' => $id, 'links' => $links->map(fn ($l) => [
            'product' => (int) $l->product_id, 'platform' => (string) $l->platform, 'url' => Scanners::safeLink((string) $l->platform, (string) $l->url),
        ])->filter(fn ($l) => $l['url'] !== null)->values(), 'search' => $search]);
    }

    /**
     * Watched products with no Noon / Amazon page yet: the runner searches the site for them and sends back what the
     * results page listed (suggest). One that was searched and matched nothing is not searched again for a few days.
     *
     * @param  array<int, int>  $ids
     * @return array<int, array{product: int, platform: string, query: string}>
     */
    private function searchList(array $ids, \Illuminate\Support\Collection $links): array
    {
        $have = $links->mapWithKeys(fn ($l) => [$l->product_id.'|'.$l->platform => true])->all();
        // When each was last searched: in the database, because applying an update clears the cache -- and with it
        // this memory, which sent the Mac through all 45 unmatched searches again on 15 Dec.
        // A search that found nothing waits 6, 12, 24, then 48 days before the next try (Learning::waitDays).
        $rows = DB::table('price_watch_searches')->whereIn('product_id', $ids ?: [0])->get(['product_id', 'platform', 'searched_at', 'misses']);
        $searched = Learning::waiting($rows);
        $misses = [];
        foreach ($rows as $x) {
            $misses[$x->product_id.'|'.$x->platform] = (int) $x->misses;
        }
        $products = DB::table('products')->leftJoin('brands', 'brands.id', '=', 'products.brand_id')
            ->whereIn('products.id', $ids ?: [0])->orderBy('products.id')->get(['products.id', 'products.name', 'brands.name as brand']);
        $out = [];
        foreach (Platforms::runnerKeys() as $k) {
            foreach ($products as $p) {
                if (count($out) >= self::MAX_SEARCH * 2) {
                    break 2;
                }
                if (isset($have[$p->id.'|'.$k]) || trim((string) $p->brand) === '' || isset($searched[$p->id.'|'.$k])) {
                    continue;
                }
                // each retry asks the site more broadly (Learning::query)
                $out[] = ['product' => (int) $p->id, 'platform' => $k, 'query' => Learning::query((string) $p->brand, (string) $p->name, $misses[$p->id.'|'.$k] ?? 0)];
            }
        }

        return $out;
    }

    /**
     * The runner's search results: {check, suggestions: [{product, platform, candidates: [{url, title}]}]}. The shop
     * decides the match (Scanners::pickRunnerSuggestion) and stores it UNCONFIRMED; the answer lists the new pages so
     * the runner reads them in the same run.
     */
    public function suggest(Request $r): JsonResponse
    {
        if (! RunnerAuth::verify($r)) {
            return $this->denied();
        }
        $in = json_decode((string) $r->getContent(), true);
        $check = $this->openCheck($in);
        $rows = $in['suggestions'] ?? null;
        if ($check === null || ! is_array($rows) || ! array_is_list($rows) || count($rows) > self::MAX_BATCH) {
            return response()->json(['error' => 'Bad request'], 422);
        }
        $watched = array_flip(Scope::productIds());
        foreach ($rows as $row) {
            if (! is_array($row) || array_diff(array_keys($row), ['product', 'platform', 'candidates']) !== []
                || ! is_int($row['product'] ?? null) || ! isset($watched[$row['product']])
                || ! is_string($row['platform'] ?? null) || ! in_array($row['platform'], Platforms::runnerKeys(), true)
                || ! is_array($row['candidates'] ?? null) || ! array_is_list($row['candidates']) || count($row['candidates']) > 8) {
                return response()->json(['error' => 'Bad suggestion row'], 422);
            }
        }
        $ids = array_values(array_unique(array_map(fn ($x) => $x['product'], $rows)));
        $products = DB::table('products')->leftJoin('brands', 'brands.id', '=', 'products.brand_id')
            ->whereIn('products.id', $ids ?: [0])->get(['products.id', 'products.name', 'products.description', 'products.short_description', 'brands.name as brand'])->keyBy('id');
        $rejected = Scanners::rejected($ids);
        $misses = Learning::misses($ids);
        $trust = Learning::summary();
        $new = [];
        foreach ($rows as $row) {
            $p = $products[$row['product']] ?? null;
            $desc = $p === null ? '' : trim((string) $p->description.' '.(string) $p->short_description);
            $pick = $p === null ? null : Scanners::pickRunnerSuggestion($row['platform'], (string) $p->brand, (string) $p->name, $row['candidates'],
                $desc, $rejected[$row['product'].'|'.$row['platform']] ?? []);
            Learning::searched($row['product'], $row['platform'], $pick !== null, $misses[$row['product'].'|'.$row['platform']] ?? 0);
            if ($pick === null) {
                continue;
            }
            // a trusted site's exact match confirms itself; anything else waits for the owner
            $sure = Learning::confirmsItself($trust[$row['platform']]['trusted'] ?? false, (string) $p->brand, (string) $p->name, $desc, $pick['title']);
            $added = DB::table('price_watch_links')->insertOrIgnore(['product_id' => $row['product'], 'platform' => $row['platform'],
                'url' => $pick['url'], 'external_id' => $pick['external_id'], 'title' => $pick['title'], 'confirmed' => $sure, 'learned' => $sure,
                'created_at' => now(), 'updated_at' => now()]);
            if ($added > 0) {
                $new[] = ['product' => $row['product'], 'platform' => $row['platform'], 'url' => $pick['url']];
            }
        }
        DB::table('price_watch_checks')->where('id', $check->id)->update(['total' => DB::raw('total + '.count($new)),
            'processed' => DB::raw('processed + '.count($rows)), 'heartbeat_at' => now(), 'updated_at' => now()]);

        return response()->json(['ok' => true, 'links' => $new]);
    }

    public function results(Request $r): JsonResponse
    {
        if (! RunnerAuth::verify($r)) {
            return $this->denied();
        }
        $in = json_decode((string) $r->getContent(), true);
        $check = $this->openCheck($in);
        if ($check === null || ! is_array($in['results'] ?? null) || count($in['results']) > self::MAX_BATCH) {
            return response()->json(['error' => 'Bad request'], 422);
        }
        $watched = array_flip(Scope::productIds());
        $clean = [];
        foreach ($in['results'] as $row) {
            $c = $this->row($row, $watched);
            if ($c === null) {
                return response()->json(['error' => 'Bad result row'], 422);
            }
            $clean[] = $c;
        }
        foreach ($clean as $c) {
            CheckRunner::record((int) $check->id, $c['product'], $c['platform'], $c['obs']);
        }
        // searches already counted in suggest; each page read adds one, never past the total
        DB::table('price_watch_checks')->where('id', $check->id)->update(['processed' => min((int) $check->total, (int) $check->processed + count($clean)),
            'heartbeat_at' => now(), 'updated_at' => now()]);

        return response()->json(['ok' => true, 'stored' => count($clean)]);
    }

    public function finish(Request $r): JsonResponse
    {
        if (! RunnerAuth::verify($r)) {
            return $this->denied();
        }
        $in = json_decode((string) $r->getContent(), true);
        $check = $this->openCheck($in);
        if ($check === null) {
            return response()->json(['error' => 'Bad request'], 422);
        }
        $found = DB::table('price_watch_observations')->where('check_id', $check->id)->where('found', true)->count();
        $ids = DB::table('price_watch_observations')->where('check_id', $check->id)->distinct()->pluck('product_id')->map(fn ($v) => (int) $v)->all();
        $report = Report::build($ids);
        $changes = 0;
        foreach ($report['products'] as $p) {
            $changes += count(array_filter($p['changes'], fn ($c) => in_array($c['platform'], Platforms::runnerKeys(), true)));
        }
        DB::table('price_watch_checks')->where('id', $check->id)->update(['status' => 'done', 'found' => $found, 'changes' => $changes,
            'processed' => (int) $check->total, 'finished_at' => now(), 'heartbeat_at' => now(), 'updated_at' => now()]);
        $mail = Mailer::afterCheck((int) $check->id, $report);

        return response()->json(['ok' => true, 'changes' => $changes, 'email' => $mail]);
    }

    private function openCheck(mixed $in): ?object
    {
        if (! is_array($in) || ! is_int($in['check'] ?? null)) {
            return null;
        }

        return DB::table('price_watch_checks')->where('id', $in['check'])->where('trigger', 'runner')->where('status', 'running')->first();
    }

    /** @param array<int, int> $watched */
    private function row(mixed $row, array $watched): ?array
    {
        if (! is_array($row) || array_diff(array_keys($row), ['product', 'platform', 'found', 'in_stock', 'price_fils', 'was_fils', 'seller', 'url', 'error']) !== []) {
            return null;
        }
        $p = $row['product'] ?? null;
        $k = $row['platform'] ?? null;
        if (! is_int($p) || ! isset($watched[$p]) || ! is_string($k) || ! in_array($k, Platforms::runnerKeys(), true) || ! is_bool($row['found'] ?? null)) {
            return null;
        }
        foreach (['price_fils', 'was_fils'] as $f) {
            if (isset($row[$f]) && (! is_int($row[$f]) || $row[$f] <= 0 || $row[$f] > 1_000_000)) {
                return null;
            }
        }
        foreach (['seller', 'url', 'error'] as $f) {
            if (isset($row[$f]) && (! is_string($row[$f]) || mb_strlen($row[$f]) > 500)) {
                return null;
            }
        }
        if (isset($row['in_stock']) && ! is_bool($row['in_stock'])) {
            return null;
        }

        return ['product' => $p, 'platform' => $k, 'obs' => [
            'found' => $row['found'], 'in_stock' => $row['in_stock'] ?? null, 'price_fils' => $row['price_fils'] ?? null,
            'was_fils' => $row['was_fils'] ?? null, 'seller' => $row['seller'] ?? null, 'url' => $row['url'] ?? null, 'error' => $row['error'] ?? null,
        ]];
    }

    private function denied(): JsonResponse
    {
        return response()->json(['error' => 'Not signed'], 401);
    }
}
