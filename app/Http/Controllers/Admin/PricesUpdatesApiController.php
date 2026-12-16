<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Services\PriceWatch\CheckRunner;
use App\Services\PriceWatch\Learning;
use App\Services\PriceWatch\Mailer;
use App\Services\PriceWatch\Platforms;
use App\Services\PriceWatch\PriceActions;
use App\Services\PriceWatch\PriceWatchSettings;
use App\Services\PriceWatch\Report;
use App\Services\PriceWatch\Scanners;
use App\Services\PriceWatch\Scope;
use App\Support\AdminRoles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Prices Updates (routes/prices-updates-admin.php). Every route sits behind EnforceAdminCapability:
 * GET = prices.view, anything else = prices.manage, the runner secret = prices.secret (owner only).
 * Every answer is built field by field; nothing returns a model.
 */
final class PricesUpdatesApiController extends Controller
{
    public function index(Request $r): JsonResponse
    {
        $report = Report::build();
        $admin = $this->admin();

        return response()->json([
            'ok' => true,
            'report' => $report,
            'settings' => $this->settingsOut(),
            'can_manage' => AdminRoles::can($admin, 'prices.manage'),
            'can_secret' => AdminRoles::can($admin, 'prices.secret'),
            'history' => $this->history(),
            'limits' => ['rows' => PriceActions::MAX_ROWS, 'pct' => PriceActions::MAX_PCT, 'aed' => PriceActions::MAX_AED],
        ]);
    }

    /** The progress bar's feed: two small rows, allowlisted. Polled every ~2 s only while a check runs. */
    public function status(): JsonResponse
    {
        CheckRunner::sweep();
        $a = CheckRunner::active();
        $last = DB::table('price_watch_checks')->whereIn('status', ['done', 'failed'])->where('trigger', '!=', 'runner')->orderByDesc('id')->first();

        $runner = DB::table('price_watch_checks')->where('trigger', 'runner')->orderByDesc('id')->first();

        return response()->json(['ok' => true, 'active' => $a ? CheckRunner::publicRow($a) : null, 'last' => $last ? CheckRunner::publicRow($last) : null,
            'runner' => $runner ? CheckRunner::publicRow($runner) : null, 'mac' => CheckRunner::macState()]);
    }

    /** The Dashboard card. */
    public function summary(): JsonResponse
    {
        $report = Report::build();
        $count = ['gone' => 0, 'up' => 0, 'seller' => 0, 'back' => 0, 'down' => 0];
        $changed = 0;
        foreach ($report['products'] as $p) {
            $changed += $p['changes'] === [] ? 0 : 1;
            foreach ($p['changes'] as $c) {
                $count[$c['type']]++;
            }
        }

        return response()->json(['ok' => true, 'products' => count($report['products']), 'changed' => $changed, 'counts' => $count,
            'checks' => $report['checks']]);
    }

    public function search(Request $r): JsonResponse
    {
        return response()->json(['ok' => true, 'results' => Scope::search((string) $r->query('q', ''))]);
    }

    public function scope(Request $r): JsonResponse
    {
        $res = Scope::change((array) $r->input('add', []), (array) $r->input('remove', []));
        if (! $res['ok']) {
            return response()->json($res, 422);
        }

        return response()->json(['ok' => true, 'added_products' => $res['added_products'], 'scope' => Scope::named(), 'products' => count(Scope::productIds())]);
    }

    public function run(Request $r): JsonResponse
    {
        $only = $r->input('only');
        if ($only !== null && (! is_array($only) || count($only) > 2000)) {
            return response()->json(['ok' => false, 'message' => 'That list could not be read.'], 422);
        }
        $res = CheckRunner::start($only === null ? 'manual' : 'added', $only, $this->admin()?->id);
        if (! $res['ok']) {
            return response()->json($res, isset($res['check']) ? 409 : 422);
        }
        // Start reading straight after the answer; the scheduler's minute is the safety net if this worker stops.
        defer(fn () => CheckRunner::work());

        return response()->json($res);
    }

    public function saveSettings(Request $r): JsonResponse
    {
        $err = PriceWatchSettings::make()->save($r->only(['auto', 'frequency', 'time', 'email_on', 'email_skip_empty', 'email_to']));
        if ($err !== []) {
            return response()->json(['ok' => false, 'message' => reset($err), 'errors' => $err], 422);
        }

        return response()->json(['ok' => true, 'settings' => $this->settingsOut()]);
    }

    /** Set, confirm or remove one product's page on one site. The URL must be on that site's own https host. */
    public function link(Request $r, int $product): JsonResponse
    {
        $platform = (string) $r->input('platform', '');
        if (! Platforms::exists($platform) || ! in_array($product, Scope::productIds(), true)) {
            return response()->json(['ok' => false, 'message' => 'Unknown product or site.'], 422);
        }
        if ($r->boolean('remove') || $r->boolean('wrong')) {
            $old = DB::table('price_watch_links')->where('product_id', $product)->where('platform', $platform)->first();
            DB::table('price_watch_links')->where('product_id', $product)->where('platform', $platform)->delete();
            if ($old !== null && $r->boolean('wrong') && (! $old->confirmed || ($old->learned ?? false))) {
                Learning::decided($platform, false);   // a page the system picked was wrong: the site loses trust
            }
            if ($old !== null && $r->boolean('wrong')) {
                // "Wrong match": never suggest this page for this product again, and drop what was read from it so
                // its price and stock stop showing. The product is searched again on the next check.
                if ($old->external_id !== null && $old->external_id !== '') {
                    DB::table('price_watch_rejects')->insertOrIgnore(['product_id' => $product, 'platform' => $platform,
                        'external_id' => (string) $old->external_id, 'created_at' => now()]);
                }
                DB::table('price_watch_observations')->where('product_id', $product)->where('platform', $platform)->where('url', $old->url)->delete();
                DB::table('price_watch_searches')->where('product_id', $product)->where('platform', $platform)->delete();
            }

            return response()->json(['ok' => true]);
        }
        $url = trim((string) $r->input('url', ''));
        $safe = Scanners::safeLink($platform, $url);
        if ($safe === null) {
            return response()->json(['ok' => false, 'message' => 'Paste the product\'s page on '.Platforms::ALL[$platform]['label'].' (https://'.Platforms::ALL[$platform]['hosts'][0].'/...).'], 422);
        }
        $ext = self::externalId($platform, $safe);
        if ($ext === null) {
            return response()->json(['ok' => false, 'message' => 'That is not a product page on '.Platforms::ALL[$platform]['label'].'.'], 422);
        }
        $old = DB::table('price_watch_links')->where('product_id', $product)->where('platform', $platform)->first();
        if ($old !== null && (string) $old->external_id === $ext && (! $old->confirmed || ($old->learned ?? false))) {
            Learning::decided($platform, true);   // the owner confirmed a page the system picked: the site earns trust
        }
        DB::table('price_watch_links')->updateOrInsert(['product_id' => $product, 'platform' => $platform],
            ['url' => $safe, 'external_id' => $ext, 'title' => null, 'confirmed' => true, 'learned' => false, 'misses' => 0, 'updated_at' => now(), 'created_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public static function externalId(string $platform, string $url): ?string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $m = [];

        return match ($platform) {
            'cw' => preg_match('#^/products/([a-z0-9][a-z0-9-]{0,180})/?$#', $path, $m) ? $m[1] : null,
            'aster' => preg_match('#/p/[a-z0-9-]{1,200}/(\d{3,12})/?$#', $path, $m) ? $m[1] : null,
            'noon' => preg_match('#/([A-Z0-9]{6,20})/p/?$#', $path, $m) ? $m[1] : null,
            'amazon' => preg_match('#/(?:dp|gp/product)/([A-Z0-9]{10})(?:[/?]|$)#', $path, $m) ? $m[1] : null,
            default => null,
        };
    }

    public function actions(Request $r): JsonResponse
    {
        $res = PriceActions::apply($r->only(['op', 'mode', 'value', 'target', 'rounding', 'ids', 'prices']), $this->admin(), 'admin');

        return response()->json($res, $res['ok'] || isset($res['skipped']) ? 200 : 422);
    }

    public function undo(string $batch): JsonResponse
    {
        $res = PriceActions::undo($batch, $this->admin());

        return response()->json($res, $res['ok'] || $res['kept'] > 0 ? 200 : 422);
    }

    public function testEmail(): JsonResponse
    {
        $to = Mailer::recipients();
        if ($to === []) {
            return response()->json(['ok' => false, 'message' => 'No address to send to: add one, or set the shop\'s merchant email under Store → Mail.'], 422);
        }
        $rows = Mailer::changed(Report::build());

        return Mailer::send(array_slice($rows, 0, 25), true)
            ? response()->json(['ok' => true, 'message' => 'Test email sent to '.implode(', ', $to).'.'])
            : response()->json(['ok' => false, 'message' => 'The email could not be sent. Check Store → Mail.'], 422);
    }

    /** Owner only. Shown ONCE; stored encrypted. Making a new one stops the old one at once. */
    public function runnerSecret(): JsonResponse
    {
        return response()->json(['ok' => true, 'secret' => PriceWatchSettings::make()->rotateSecret(),
            'message' => 'Copy it into the Mac runner now: it is not shown again. The old key stopped working.']);
    }

    private function settingsOut(): array
    {
        $s = PriceWatchSettings::make()->values();

        return $s + [
            'frequencies' => PriceWatchSettings::FREQUENCIES,
            'times' => PriceWatchSettings::TIMES,
            'default_to' => Mailer::recipients(),
            'has_secret' => PriceWatchSettings::make()->secret() !== null,
            'next_at' => CheckRunner::nextScheduled()?->toIso8601String(),
        ];
    }

    /** The last 20 price actions, one row per batch, for Undo. */
    private function history(): array
    {
        return DB::table('price_change_log')->selectRaw('batch, MIN(summary) as summary, MIN(created_at) as at, COUNT(*) as n, MAX(undone_at) as undone, MIN(admin_user_id) as who, MAX(id) as id')
            ->groupBy('batch')->orderByDesc('at')->orderByDesc('id')->limit(20)->get()
            ->map(fn ($b) => ['batch' => (string) $b->batch, 'summary' => (string) $b->summary, 'at' => $b->at, 'products' => (int) $b->n, 'undone' => $b->undone !== null])->all();
    }

    private function admin(): ?AdminUser
    {
        $a = auth('admin')->user();

        return $a instanceof AdminUser ? $a : null;
    }
}
