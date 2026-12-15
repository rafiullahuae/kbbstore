<?php

declare(strict_types=1);

namespace App\Services\PriceWatch;

use App\Services\SettingsService;
use Illuminate\Support\Facades\Crypt;

/**
 * Prices Updates -> Settings. Every value is read through SettingsService (once per request, SettingsRequestMemo)
 * and every write is validated here; a select stores one of its own options or the default.
 *
 * DEFAULTS ARE WHAT THE OWNER ASKED FOR (15 Dec 2026): "by default keep bi weekly. Monday morning and Thursday
 * morning" -- automatic checks ON, twice a week, Monday and Thursday, 07:30 UAE time; the email ON, only changed
 * products, nothing sent when nothing changed.
 */
final class PriceWatchSettings
{
    public const FREQUENCIES = [
        'twice_weekly' => 'Twice a week (Monday and Thursday)',
        'weekly' => 'Every week (Monday)',
        'biweekly' => 'Every 2 weeks (Monday)',
    ];

    public const TIMES = ['06:00', '06:30', '07:00', '07:30', '08:00', '08:30', '09:00', '10:00', '12:00', '14:00', '18:00', '21:00'];

    public const DEFAULTS = [
        'prices_auto' => '1',
        'prices_frequency' => 'twice_weekly',
        'prices_time' => '07:30',
        'prices_email_on' => '1',
        'prices_email_skip_empty' => '1',
        'prices_email_to' => '',
    ];

    public const SECRET_KEY = 'prices_runner_secret';

    public const MAX_RECIPIENTS = 5;

    public function __construct(private SettingsService $settings) {}

    public static function make(): self
    {
        return app(self::class);
    }

    /** @return array{auto: bool, frequency: string, time: string, email_on: bool, email_skip_empty: bool, email_to: list<string>} */
    public function values(): array
    {
        $g = fn (string $k) => (string) ($this->settings->get($k, self::DEFAULTS[$k]) ?? self::DEFAULTS[$k]);
        $freq = $g('prices_frequency');
        $time = $g('prices_time');

        return [
            'auto' => $g('prices_auto') !== '0',
            'frequency' => isset(self::FREQUENCIES[$freq]) ? $freq : 'twice_weekly',
            'time' => in_array($time, self::TIMES, true) ? $time : '07:30',
            'email_on' => $g('prices_email_on') !== '0',
            'email_skip_empty' => $g('prices_email_skip_empty') !== '0',
            'email_to' => self::recipients($g('prices_email_to')),
        ];
    }

    /**
     * @param  array<string, mixed>  $in
     * @return array<string, string> field => message, empty when saved
     */
    public function save(array $in): array
    {
        $err = [];
        $w = [];
        if (array_key_exists('auto', $in)) {
            $w['prices_auto'] = filter_var($in['auto'], FILTER_VALIDATE_BOOL) ? '1' : '0';
        }
        if (array_key_exists('frequency', $in)) {
            isset(self::FREQUENCIES[(string) $in['frequency']]) ? $w['prices_frequency'] = (string) $in['frequency'] : $err['frequency'] = 'Pick one of the options.';
        }
        if (array_key_exists('time', $in)) {
            in_array((string) $in['time'], self::TIMES, true) ? $w['prices_time'] = (string) $in['time'] : $err['time'] = 'Pick one of the times.';
        }
        if (array_key_exists('email_on', $in)) {
            $w['prices_email_on'] = filter_var($in['email_on'], FILTER_VALIDATE_BOOL) ? '1' : '0';
        }
        if (array_key_exists('email_skip_empty', $in)) {
            $w['prices_email_skip_empty'] = filter_var($in['email_skip_empty'], FILTER_VALIDATE_BOOL) ? '1' : '0';
        }
        if (array_key_exists('email_to', $in)) {
            $raw = is_array($in['email_to']) ? implode(',', array_map('strval', $in['email_to'])) : (string) $in['email_to'];
            $parts = array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', $raw) ?: [])));
            $ok = self::recipients($raw);
            if (count($parts) !== count($ok)) {
                $err['email_to'] = 'One of those is not an email address.';
            } elseif (count($ok) > self::MAX_RECIPIENTS) {
                $err['email_to'] = 'Up to '.self::MAX_RECIPIENTS.' addresses.';
            } else {
                $w['prices_email_to'] = implode(', ', $ok);
            }
        }
        if ($err !== []) {
            return $err;
        }
        foreach ($w as $k => $v) {
            $this->settings->set($k, $v);
        }

        return [];
    }

    /** @return list<string> valid, de-duplicated, lower-cased addresses */
    public static function recipients(string $raw): array
    {
        $out = [];
        foreach (preg_split('/[\s,;]+/', $raw) ?: [] as $p) {
            $p = strtolower(trim($p));
            if ($p !== '' && strlen($p) <= 191 && filter_var($p, FILTER_VALIDATE_EMAIL) !== false && ! preg_match('/[\r\n]/', $p)) {
                $out[$p] = true;
            }
        }

        return array_keys($out);
    }

    /** The runner's shared secret, decrypted; null when none was ever made. Stored encrypted, never autoloaded. */
    public function secret(): ?string
    {
        $enc = (string) ($this->settings->get(self::SECRET_KEY, '') ?? '');
        if ($enc === '') {
            return null;
        }
        try {
            $s = Crypt::decryptString($enc);
        } catch (\Throwable) {
            return null;
        }

        return strlen($s) >= 32 ? $s : null;
    }

    /** A new secret (64 hex chars, 256 bits); the old one stops working at once. Returned ONCE, never shown again. */
    public function rotateSecret(): string
    {
        $s = bin2hex(random_bytes(32));
        $this->settings->set(self::SECRET_KEY, Crypt::encryptString($s), false);

        return $s;
    }
}
