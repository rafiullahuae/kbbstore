<?php

declare(strict_types=1);

namespace App\Http\Controllers\PriceRunner;

use App\Http\Controllers\Controller;
use App\Services\PriceWatch\CheckRunner;
use App\Services\PriceWatch\Mailer;
use App\Services\PriceWatch\Platforms;
use App\Services\PriceWatch\Report;
use App\Services\PriceWatch\RunnerAuth;
use App\Services\PriceWatch\Scanners;
use App\Services\PriceWatch\Scope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The Mac runner's three calls (routes/price-runner.php). Signed (RunnerAuth); no session, no cookie.
 *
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
        $now = now();
        $id = DB::table('price_watch_checks')->insertGetId(['trigger' => 'runner', 'status' => 'running', 'total' => count($links),
            'processed' => 0, 'started_at' => $now, 'heartbeat_at' => $now, 'created_at' => $now, 'updated_at' => $now]);

        return response()->json(['check' => $id, 'links' => $links->map(fn ($l) => [
            'product' => (int) $l->product_id, 'platform' => (string) $l->platform, 'url' => Scanners::safeLink((string) $l->platform, (string) $l->url),
        ])->filter(fn ($l) => $l['url'] !== null)->values()]);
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
        $n = DB::table('price_watch_observations')->where('check_id', $check->id)->count();
        DB::table('price_watch_checks')->where('id', $check->id)->update(['processed' => min((int) $check->total, $n), 'heartbeat_at' => now(), 'updated_at' => now()]);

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
