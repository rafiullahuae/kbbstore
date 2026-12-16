<?php

declare(strict_types=1);

namespace App\Http\Controllers\OwnerApp;

use App\Http\Controllers\Controller;
use App\Services\PriceWatch\CheckRunner;
use App\Services\PriceWatch\PriceActions;
use App\Services\PriceWatch\Report;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Prices Updates on the phone (Lane PRICES): the console's report, Start check with its live progress, and the
 * single / bulk price actions -- the SAME services the console uses (Report, CheckRunner, PriceActions), so one
 * rule decides everything. prices.view to read, prices.manage to change, checked here before anything else.
 */
final class PricesController extends Controller
{
    use Concerns;

    public function show(Request $request): JsonResponse
    {
        if ($r = $this->refuse($request, 'prices.view')) {
            return $r;
        }
        $report = Report::build();

        return response()->json(['ok' => true, 'products' => $report['products'], 'platforms' => $report['platforms'], 'scope' => $report['scope'],
            'checks' => $report['checks'], 'can_manage' => $this->may($request, 'prices.manage'),
            'limits' => ['rows' => PriceActions::MAX_ROWS, 'pct' => PriceActions::MAX_PCT, 'aed' => PriceActions::MAX_AED]]);
    }

    /** The progress bar's feed, polled every ~2 s only while a check runs and this screen is open. */
    public function status(Request $request): JsonResponse
    {
        if ($r = $this->refuse($request, 'prices.view')) {
            return $r;
        }
        CheckRunner::sweep();
        $a = CheckRunner::active();
        $last = DB::table('price_watch_checks')->whereIn('status', ['done', 'failed'])->where('trigger', '!=', 'runner')->orderByDesc('id')->first();

        return response()->json(['ok' => true, 'active' => $a ? CheckRunner::publicRow($a) : null, 'last' => $last ? CheckRunner::publicRow($last) : null]);
    }

    public function run(Request $request): JsonResponse
    {
        if ($r = $this->refuse($request, 'prices.manage')) {
            return $r;
        }
        $res = CheckRunner::start('manual', null, $this->admin($request)?->id);
        if ($res['ok']) {
            defer(fn () => CheckRunner::work());
        }

        return response()->json($res + ['ok' => $res['ok']], $res['ok'] ? 200 : (isset($res['check']) ? 409 : 422));
    }

    public function actions(Request $request): JsonResponse
    {
        if ($r = $this->refuse($request, 'prices.manage')) {
            return $r;
        }
        $res = PriceActions::apply($request->only(['op', 'mode', 'value', 'target', 'rounding', 'ids', 'prices']), $this->admin($request), 'owner-app');

        return response()->json($res, $res['ok'] || isset($res['skipped']) ? 200 : 422);
    }

    public function undo(Request $request, string $batch): JsonResponse
    {
        if ($r = $this->refuse($request, 'prices.manage')) {
            return $r;
        }
        $res = PriceActions::undo($batch, $this->admin($request));

        return response()->json($res, $res['ok'] || $res['kept'] > 0 ? 200 : 422);
    }
}
