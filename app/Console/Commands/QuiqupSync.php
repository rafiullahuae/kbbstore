<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\Shipment;
use App\Services\Quiqup\QuiqupPoller;
use App\Services\Quiqup\ShipmentSync;
use Illuminate\Console\Command;

/**
 * kbb:quiqup-sync -- the minute cron's Quiqup tick (QUIQUP-PLAN §6.3).
 *
 * Scheduled everyMinute()->withoutOverlapping(5)->runInBackground() in
 * routes/console.php. There is NO queue worker on the live host, so this tick
 * (and the open admin page) is the only thing that does background work:
 *
 *   1. re-apply events whose apply failed (applied_at NULL, <= 50)
 *   2. finish creates a closed tab left queued (<= 5)
 *   3. poll shipments whose next_poll_at is due (30 calls/h ceiling)
 *
 * IDLE COST: one indexed query. Every piece of owed work sets
 * shipments.next_poll_at, so "is anything due?" is one EXISTS on that index,
 * and the tick returns when it is not.
 *
 *   --dry       say what is due, call nothing
 *   --order=ID  read that order's booking from Quiqup now
 */
final class QuiqupSync extends Command
{
    protected $signature = 'kbb:quiqup-sync {--dry : List what is due without calling Quiqup} {--order= : Refresh one order\'s booking now}';

    protected $description = 'Quiqup: re-apply missed events, finish queued bookings, poll due shipments';

    public function handle(ShipmentSync $sync, QuiqupPoller $poller): int
    {
        if ($this->option('order') !== null) {
            return $this->refreshOne($poller, (int) $this->option('order'));
        }

        $this->matchDelivered();

        $due = Shipment::query()
            ->whereNotNull('next_poll_at')
            ->where('next_poll_at', '<=', now()->format('Y-m-d H:i:s.u'))
            ->exists();

        if (! $due) {
            return self::SUCCESS;
        }

        if ($this->option('dry')) {
            $rows = Shipment::query()->whereNotNull('next_poll_at')->where('next_poll_at', '<=', now()->format('Y-m-d H:i:s.u'))
                ->orderBy('next_poll_at')->orderBy('id')->limit(100)->get(['order_id', 'qq_id', 'job', 'state', 'next_poll_at']);
            foreach ($rows as $r) {
                $this->line(sprintf('order %d  quiqup %s  %s/%s  due %s', $r->order_id, $r->qq_id ?? '-', $r->job, $r->state ?? '-', $r->next_poll_at));
            }
            $this->line('Calls used this hour: ' . QuiqupPoller::spentThisHour() . '/' . QuiqupPoller::HOURLY_CEILING);

            return self::SUCCESS;
        }

        $reapplied = $sync->reapplyPending(50);
        $created = $this->finishQueued();
        $polled = $poller->pollDue();

        if ($reapplied + $created + $polled['polled'] > 0) {
            $this->line(sprintf('quiqup: re-applied %d, booked %d, polled %d (%d changed, %d calls)', $reapplied, $created, $polled['polled'], $polled['changed'], $polled['calls']));
        }

        return self::SUCCESS;
    }

    /**
     * Every 15 minutes while Live, with the switch on (Store -> Quiqup -> Activity):
     * link the orders booked in Quiqdash to their website orders and apply Quiqup's
     * state (DeliveredMatcher). The webhook links most of them at once; this
     * catches the rest. One or two reads of the hourly 30.
     */
    protected function matchDelivered(): void
    {
        // The quarter-hour's mark FIRST: the other minutes cost no read at all (the cron's one-query budget).
        if ($this->option('dry') || ! \Illuminate\Support\Facades\Cache::add(self::matchKey(), 1, 960)) {
            return;
        }

        $settings = app(\App\Services\Quiqup\QuiqupSettings::class);

        if ($settings->mode() !== 'live' || ! ($settings->options()['match_auto'] ?? true)) {
            return;
        }

        $r = app(\App\Services\Quiqup\DeliveredMatcher::class)->run(true, 2);

        if ($r['ok'] && $r['done'] !== []) {
            $settings->setOption('match_last', ['at' => now()->toIso8601String(), 'by' => 'automatic check',
                'done' => count($r['done']), 'numbers' => array_slice(array_column($r['done'], 'number'), 0, 50)]);
            $this->line('quiqup: linked ' . count($r['done']) . ' order(s) booked in Quiqdash');
        }
    }

    /** One key per quarter hour: the Quiqdash link sweep runs at most every 15 minutes (2 reads, of the hourly 30). */
    public static function matchKey(): string
    {
        return 'quiqup:match:' . now()->format('YmdH') . intdiv((int) now()->format('i'), 15);
    }

    /** Step 2: finish what a closed tab left queued, 5 a tick. */
    protected function finishQueued(): int
    {
        return app(\App\Services\Quiqup\ShipmentCreator::class)->runDue(5);
    }

    private function refreshOne(QuiqupPoller $poller, int $orderId): int
    {
        $s = Shipment::query()->where('order_id', $orderId)->orderByDesc('id')->first();

        if ($s === null || Order::withTrashed()->find($orderId) === null) {
            $this->error('No Quiqup booking for order ' . $orderId . '.');

            return self::FAILURE;
        }

        $r = $poller->refresh($s);
        $this->line($r->ok() ? 'Refreshed: ' . (Shipment::query()->find($s->getKey())?->state ?? '-') : $r->message());

        return $r->ok() ? self::SUCCESS : self::FAILURE;
    }
}
