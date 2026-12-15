<?php

declare(strict_types=1);

namespace App\Services\PriceWatch;

use App\Mail\PriceWatchReport;
use App\Services\Mail\MailConfigurator;
use App\Services\Mail\MailLog;
use App\Services\Mail\OrderMailer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * The "what changed" email. Only products that changed since the previous report, worst first (became
 * unavailable, price up, seller changed, became available, price down). Nothing changed and "skip when nothing
 * changed" is on (the default) -> no email at all. Recipients default to the shop's merchant address.
 */
final class Mailer
{
    /** @return list<string> */
    public static function recipients(): array
    {
        $s = PriceWatchSettings::make()->values();
        if ($s['email_to'] !== []) {
            return $s['email_to'];
        }
        $m = trim(app(OrderMailer::class)->merchantAddress());

        return filter_var($m, FILTER_VALIDATE_EMAIL) ? [$m] : [];
    }

    /** The changed products of a report, worst first. @return list<array<string, mixed>> */
    public static function changed(array $report): array
    {
        $rows = array_values(array_filter($report['products'], fn ($p) => $p['changes'] !== []));
        usort($rows, fn ($a, $b) => [Report::SEVERITY[$a['changes'][0]['type']], $a['brand'], $a['name']]
            <=> [Report::SEVERITY[$b['changes'][0]['type']], $b['brand'], $b['name']]);

        return $rows;
    }

    /** After a finished check: send, or skip, and note it on the row. Never throws. */
    public static function afterCheck(int $checkId, array $report): string
    {
        try {
            $s = PriceWatchSettings::make()->values();
            if (! $s['email_on']) {
                return 'off';
            }
            $rows = self::changed($report);
            if ($rows === [] && $s['email_skip_empty']) {
                return 'skipped';
            }

            return self::send($rows, false) ? self::mark($checkId) : 'failed';
        } catch (\Throwable $e) {
            Log::error('prices updates: report email failed', ['check' => $checkId, 'error' => $e->getMessage()]);

            return 'failed';
        }
    }

    private static function mark(int $checkId): string
    {
        DB::table('price_watch_checks')->where('id', $checkId)->update(['mailed_at' => now()]);

        return 'sent';
    }

    /** @param list<array<string, mixed>> $rows */
    public static function send(array $rows, bool $test): bool
    {
        $to = self::recipients();
        if ($to === []) {
            return false;
        }
        try {
            app(MailLog::class)->labelNext($test ? 'prices.test' : 'prices.report');
            Mail::mailer(MailConfigurator::MAILER)->to($to)->send(new PriceWatchReport($rows, $test));

            return true;
        } catch (\Throwable $e) {
            try {
                app(MailLog::class)->recordFailure($e);
            } catch (\Throwable) {
            }
            Log::error('prices updates: email could not be sent', ['exception' => $e::class]);

            return false;
        }
    }
}
