<?php

declare(strict_types=1);

namespace App\Services\PriceWatch;

use App\Support\StoreTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Starts, runs and watches a check. ONE AT A TIME, by construction:
 *
 *   start()  takes a short atomic lock, sweeps stalled runs, and refuses with a sentence naming the run in progress
 *            ("A check is already running -- started 07:30 by the Monday schedule, 12 of 35 products done") when
 *            one is queued or running. The new row is `queued`.
 *   work()   (the scheduler, every minute; and right after the response for a manual start) takes the long RUN
 *            lock, then runs the oldest queued check -- or resumes a running one whose heartbeat stopped (the PHP
 *            worker that held it was killed) -- product by product, writing processed / total / the site being read
 *            and a heartbeat after every product, so a reload shows the same progress bar.
 *   sweep()  a run with no heartbeat for STALL_MINUTES is marked failed with a sentence, and the lock is let go.
 *
 * The schedule (Prices Updates -> Settings): ON by default, twice a week, Monday and Thursday at 07:30 UAE time;
 * or every Monday; or every second Monday. due() decides; a scheduled check starts once per due day.
 */
final class CheckRunner
{
    public const STALL_MINUTES = 10;

    /** A running check whose heartbeat is older than this is resumed by the next work() (its worker died). */
    public const RESUME_SECONDS = 120;

    public const RUN_LOCK = 'price-watch:run';

    /** Pause between two requests to one site, in microseconds; tests set 0. */
    public static int $pause = 400_000;

    /** When a check last asked for the Mac (unix time), and when the Mac last asked whether it is wanted. */
    public const MAC_WANTED = 'price-watch:mac-wanted';

    public const MAC_SEEN = 'price-watch:mac-seen';

    /** A request the Mac has not picked up in this long is dropped: the next schedule asks again. */
    public const MAC_WANT_HOURS = 48;

    /** Ask the owner's Mac to read Noon and Amazon. Every Start, schedule and "check the new products" does. */
    public static function wantMac(): void
    {
        Cache::forever(self::MAC_WANTED, now()->getTimestamp());
    }

    /**
     * The Mac's question, once a minute: is there Noon / Amazon work for me? Yes when a check asked after the Mac's
     * last run began, and no Mac run is moving right now.
     */
    public static function macShouldRun(): bool
    {
        $w = Cache::get(self::MAC_WANTED);
        if (! is_int($w) || $w < now()->getTimestamp() - self::MAC_WANT_HOURS * 3600) {
            return false;
        }
        $r = DB::table('price_watch_checks')->where('trigger', 'runner')->orderByDesc('id')->first(['status', 'started_at', 'heartbeat_at']);
        if ($r === null) {
            return true;
        }
        if (in_array($r->status, ['queued', 'running'], true) && $r->heartbeat_at !== null
            && CarbonImmutable::parse((string) $r->heartbeat_at)->getTimestamp() > now()->getTimestamp() - self::STALL_MINUTES * 60) {
            return false;
        }

        return $r->started_at === null || CarbonImmutable::parse((string) $r->started_at)->getTimestamp() < $w;
    }

    /** What the screens show about the Mac. Allowlisted: two times and two flags. */
    public static function macState(): array
    {
        $seen = Cache::get(self::MAC_SEEN);

        return [
            'key' => PriceWatchSettings::make()->secret() !== null,
            'seen_at' => is_int($seen) ? CarbonImmutable::createFromTimestamp($seen)->toIso8601String() : null,
            'online' => is_int($seen) && $seen > now()->getTimestamp() - 180,
            'waiting' => self::macShouldRun(),
        ];
    }

    /** @return object|null the queued or running check */
    public static function active(): ?object
    {
        return DB::table('price_watch_checks')->whereIn('status', ['queued', 'running'])->where('trigger', '!=', 'runner')->orderBy('id')->first();
    }

    /**
     * @param  list<int>|null  $only
     * @return array{ok: bool, message: string, check?: array<string, mixed>}
     */
    public static function start(string $trigger, ?array $only = null, ?int $adminId = null): array
    {
        $lock = Cache::lock('price-watch:start', 10);
        if (! $lock->get()) {
            return ['ok' => false, 'message' => 'A check is being started right now. Wait a moment.'];
        }
        try {
            self::sweep();
            if ($a = self::active()) {
                return ['ok' => false, 'message' => self::busySentence($a), 'check' => self::publicRow($a)];
            }
            $ids = $only === null ? Scope::productIds() : array_values(array_intersect(array_map('intval', $only), Scope::productIds()));
            if ($ids === []) {
                return ['ok' => false, 'message' => $only === null ? 'Nothing to check: add a brand or a category under Prices Updates → Settings.' : 'Those products are not in the list being checked.'];
            }
            $now = now();
            $id = DB::table('price_watch_checks')->insertGetId([
                'trigger' => $trigger, 'status' => 'queued', 'product_ids' => $only === null ? null : json_encode($ids),
                'total' => count($ids), 'processed' => 0, 'started_by' => $adminId,
                'heartbeat_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]);

            self::wantMac();

            return ['ok' => true, 'message' => 'Check started: '.count($ids).' product'.(count($ids) === 1 ? '' : 's').'.', 'check' => self::publicRow(DB::table('price_watch_checks')->find($id))];
        } finally {
            $lock->release();
        }
    }

    /** Mark runs that stopped moving as failed. Returns how many. */
    public static function sweep(): int
    {
        $cut = now()->subMinutes(self::STALL_MINUTES);

        return DB::table('price_watch_checks')->whereIn('status', ['queued', 'running'])
            ->where(fn ($q) => $q->where('heartbeat_at', '<', $cut)->orWhereNull('heartbeat_at'))
            ->update(['status' => 'failed', 'finished_at' => now(), 'updated_at' => now(),
                'error' => 'Stopped: no progress for '.self::STALL_MINUTES.' minutes. Start it again; what it had read is kept.']);
    }

    /** The scheduler's minute: sweep, start the scheduled check when due, run what is waiting. */
    public static function tick(?CarbonImmutable $now = null): void
    {
        self::sweep();
        if (self::due($now)) {
            self::start('scheduled');
        }
        self::work();
    }

    /** Run the waiting check, if any, under the run lock. False when another process holds it. */
    public static function work(): bool
    {
        $lock = Cache::lock(self::RUN_LOCK, 3600);
        if (! $lock->get()) {
            return false;
        }
        try {
            $c = DB::table('price_watch_checks')->where('trigger', '!=', 'runner')
                ->where(fn ($q) => $q->where('status', 'queued')
                    ->orWhere(fn ($r) => $r->where('status', 'running')->where('heartbeat_at', '<', now()->subSeconds(self::RESUME_SECONDS))))
                ->orderBy('id')->first();
            if ($c !== null) {
                self::run($c);
            }

            return true;
        } finally {
            $lock->release();
        }
    }

    private static function run(object $c): void
    {
        @set_time_limit(0);
        $id = (int) $c->id;
        $ids = $c->product_ids ? array_map('intval', (array) json_decode((string) $c->product_ids, true)) : Scope::productIds();
        DB::table('price_watch_checks')->where('id', $id)->update(['status' => 'running', 'total' => count($ids),
            'started_at' => $c->started_at ?? now(), 'heartbeat_at' => now(), 'updated_at' => now()]);

        try {
            $servers = Platforms::serverKeys();
            $done = DB::table('price_watch_observations')->where('check_id', $id)->get(['product_id', 'platform'])
                ->mapWithKeys(fn ($r) => [$r->product_id.'|'.$r->platform => true])->all();
            $links = [];
            foreach (DB::table('price_watch_links')->whereIn('product_id', $ids ?: [0])->whereIn('platform', $servers)->get() as $l) {
                $links[(int) $l->product_id][(string) $l->platform] = $l;
            }
            $products = DB::table('products')->leftJoin('brands', 'brands.id', '=', 'products.brand_id')
                ->whereIn('products.id', $ids ?: [0])->get(['products.id', 'products.name', 'products.description', 'products.short_description', 'brands.name as brand'])->keyBy('id');
            $rejected = Scanners::rejected($ids);
            // the same search memory as the Mac's: a product that matched nothing is not searched again until it is due
            $searchRows = DB::table('price_watch_searches')->whereIn('product_id', $ids ?: [0])->whereIn('platform', $servers)->get(['product_id', 'platform', 'searched_at', 'misses']);
            $waiting = Learning::waiting($searchRows);
            $misses = [];
            foreach ($searchRows as $x) {
                $misses[$x->product_id.'|'.$x->platform] = (int) $x->misses;
            }
            $trust = Learning::summary();

            foreach (array_values($ids) as $i => $pid) {
                foreach ($servers as $k) {
                    if (isset($done[$pid.'|'.$k])) {
                        continue;
                    }
                    DB::table('price_watch_checks')->where('id', $id)->update(['current_platform' => $k, 'heartbeat_at' => now()]);
                    $link = $links[$pid][$k] ?? null;
                    if ($link === null && ! isset($waiting[$pid.'|'.$k]) && ($p = $products[$pid] ?? null) !== null && trim((string) $p->brand) !== '') {
                        $desc = trim((string) $p->description.' '.(string) $p->short_description);
                        $tries = $misses[$pid.'|'.$k] ?? 0;
                        $found = Scanners::discover($k, (string) $p->brand, (string) $p->name, $desc, $rejected[$pid.'|'.$k] ?? [],
                            Learning::query((string) $p->brand, (string) $p->name, $tries));
                        self::pause();
                        Learning::searched($pid, $k, $found !== null, $tries);
                        if ($found !== null) {
                            $sure = Learning::confirmsItself($trust[$k]['trusted'] ?? false, (string) $p->brand, (string) $p->name, $desc, $found['title']);
                            DB::table('price_watch_links')->insertOrIgnore(['product_id' => $pid, 'platform' => $k, 'url' => $found['url'],
                                'external_id' => $found['external_id'], 'title' => mb_substr($found['title'], 0, 200), 'confirmed' => $sure, 'learned' => $sure,
                                'created_at' => now(), 'updated_at' => now()]);
                            $link = (object) ['url' => $found['url'], 'external_id' => $found['external_id']];
                        }
                    }
                    $obs = $link === null
                        ? ['found' => false, 'in_stock' => null, 'price_fils' => null, 'was_fils' => null, 'seller' => null, 'url' => null, 'error' => null]
                        : Scanners::scan($k, ['url' => (string) $link->url, 'external_id' => $link->external_id]);
                    if ($link !== null) {
                        self::pause();
                    }
                    self::record($id, $pid, $k, $obs);
                }
                DB::table('price_watch_checks')->where('id', $id)->update(['processed' => $i + 1, 'heartbeat_at' => now(), 'updated_at' => now()]);
            }

            $found = DB::table('price_watch_observations')->where('check_id', $id)->where('found', true)->count();
            DB::table('price_watch_checks')->where('id', $id)->update(['status' => 'done', 'processed' => count($ids), 'current_platform' => null,
                'found' => $found, 'finished_at' => now(), 'heartbeat_at' => now(), 'updated_at' => now()]);
        } catch (\Throwable $e) {
            Log::error('prices updates: check failed', ['check' => $id, 'error' => $e->getMessage()]);
            DB::table('price_watch_checks')->where('id', $id)->update(['status' => 'failed', 'finished_at' => now(), 'updated_at' => now(),
                'error' => 'The check stopped with an error. Start it again; what it had read is kept.']);

            return;
        }

        $report = Report::build($c->product_ids ? $ids : null);
        $changes = array_sum(array_map(fn ($p) => count($p['changes']), $report['products']));
        DB::table('price_watch_checks')->where('id', $id)->update(['changes' => $changes]);
        Mailer::afterCheck($id, $report);
    }

    /** One observation, re-checked here: the seller rule and the link host are decided by this server. */
    public static function record(int $checkId, int $productId, string $platform, array $o): void
    {
        $seller = Platforms::sellerLabel($platform, isset($o['seller']) ? (string) $o['seller'] : null);
        $num = static fn ($v) => is_int($v) && $v > 0 && $v <= 1_000_000 ? $v : null;
        DB::table('price_watch_observations')->updateOrInsert(
            ['check_id' => $checkId, 'product_id' => $productId, 'platform' => $platform],
            [
                'found' => (bool) ($o['found'] ?? false),
                'in_stock' => isset($o['in_stock']) ? (bool) $o['in_stock'] : null,
                'price_fils' => $num($o['price_fils'] ?? null),
                'was_fils' => $num($o['was_fils'] ?? null),
                'seller' => $seller,
                'eligible' => Platforms::eligible($platform, $seller),
                'url' => Scanners::safeLink($platform, isset($o['url']) ? (string) $o['url'] : null),
                'error' => isset($o['error']) ? mb_substr((string) $o['error'], 0, 191) : null,
                'observed_at' => now(),
            ]
        );
        // a page that keeps answering "gone" is dropped and searched for afresh (Learning::pageRead)
        Learning::pageRead($productId, $platform, Scanners::safeLink($platform, isset($o['url']) ? (string) $o['url'] : null),
            (bool) ($o['found'] ?? false), isset($o['error']) ? (string) $o['error'] : null);
    }

    private static function pause(): void
    {
        if (self::$pause > 0) {
            usleep(self::$pause);
        }
    }

    /** Is the scheduled check due now? Store time (Asia/Dubai). */
    public static function due(?CarbonImmutable $now = null): bool
    {
        $s = PriceWatchSettings::make()->values();
        if (! $s['auto']) {
            return false;
        }
        $now = ($now ?? CarbonImmutable::now())->setTimezone(StoreTime::timezone());
        if (! self::dayMatches($now, $s['frequency'])) {
            return false;
        }
        [$h, $m] = array_map('intval', explode(':', $s['time']));
        if ($now->lt($now->setTime($h, $m))) {
            return false;
        }
        $dayStartUtc = $now->startOfDay()->utc();

        return ! DB::table('price_watch_checks')->where('trigger', 'scheduled')->where('created_at', '>=', $dayStartUtc)->exists();
    }

    private static function dayMatches(CarbonImmutable $local, string $freq): bool
    {
        $dow = (int) $local->dayOfWeekIso;   // 1 = Monday ... 7 = Sunday
        if ($freq === 'twice_weekly') {
            return $dow === 1 || $dow === 4;
        }
        if ($dow !== 1) {
            return false;
        }
        if ($freq === 'weekly') {
            return true;
        }
        $last = DB::table('price_watch_checks')->where('trigger', 'scheduled')->orderByDesc('id')->value('created_at');

        return $last === null || CarbonImmutable::parse((string) $last)->lt($local->utc()->subDays(13));
    }

    /** The next scheduled start, for "Next check: Thursday 07:30". Null when automatic checks are off. */
    public static function nextScheduled(?CarbonImmutable $from = null): ?CarbonImmutable
    {
        $s = PriceWatchSettings::make()->values();
        if (! $s['auto']) {
            return null;
        }
        $tz = StoreTime::timezone();
        $from = ($from ?? CarbonImmutable::now())->setTimezone($tz);
        [$h, $m] = array_map('intval', explode(':', $s['time']));
        $last = DB::table('price_watch_checks')->where('trigger', 'scheduled')->orderByDesc('id')->value('created_at');
        for ($i = 0; $i <= 21; $i++) {
            $d = $from->startOfDay()->addDays($i)->setTime($h, $m);
            if ($d->lte($from) && ! ($i === 0 && self::due($from))) {
                continue;
            }
            $dow = (int) $d->dayOfWeekIso;
            $ok = match ($s['frequency']) {
                'twice_weekly' => $dow === 1 || $dow === 4,
                'weekly' => $dow === 1,
                default => $dow === 1 && ($last === null || CarbonImmutable::parse((string) $last)->lt($d->utc()->subDays(13))),
            };
            if ($ok) {
                return $d;
            }
        }

        return null;
    }

    public static function busySentence(object $a): string
    {
        $who = match ((string) $a->trigger) {
            'scheduled' => 'by the '.(CarbonImmutable::parse((string) $a->created_at)->setTimezone(StoreTime::timezone())->format('l')).' schedule',
            'added' => 'for newly added products',
            default => 'by hand',
        };
        $at = CarbonImmutable::parse((string) ($a->started_at ?? $a->created_at))->setTimezone(StoreTime::timezone())->format('H:i');

        return $a->status === 'queued'
            ? 'A check is about to start ('.$who.', '.(int) $a->total.' products). Wait for it to finish.'
            : 'A check is already running — started '.$at.' '.$who.', '.(int) $a->processed.' of '.(int) $a->total.' products done.';
    }

    /** The ONLY fields of a check any screen or endpoint returns. */
    public static function publicRow(object $c): array
    {
        $total = max(0, (int) $c->total);
        $done = min($total, max(0, (int) $c->processed));

        return [
            'id' => (int) $c->id,
            'trigger' => in_array($c->trigger, ['scheduled', 'manual', 'added', 'runner', 'seed'], true) ? $c->trigger : 'manual',
            'status' => in_array($c->status, ['queued', 'running', 'done', 'failed'], true) ? $c->status : 'failed',
            'total' => $total,
            'processed' => $done,
            'percent' => self::percent($done, $total),
            'platform' => Platforms::exists($c->current_platform ?? null) ? Platforms::ALL[$c->current_platform]['label'] : null,
            'found' => (int) ($c->found ?? 0),
            'changes' => (int) ($c->changes ?? 0),
            'error' => $c->error === null ? null : (string) $c->error,
            'started_at' => $c->started_at ?? $c->created_at ?? null,
            'finished_at' => $c->finished_at ?? null,
            'message' => in_array($c->status, ['queued', 'running'], true) ? self::busySentence($c) : null,
        ];
    }

    public static function percent(int $done, int $total): int
    {
        return $total <= 0 ? 0 : (int) min(100, max(0, floor($done * 100 / $total)));
    }
}
