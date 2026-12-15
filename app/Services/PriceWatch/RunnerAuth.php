<?php

declare(strict_types=1);

namespace App\Services\PriceWatch;

use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The signed channel from the owner's Mac (tools/price-runner). Every request carries
 *
 *   X-KBB-Timestamp  unix seconds, within WINDOW of this server's clock
 *   X-KBB-Nonce      16-64 chars [A-Za-z0-9_-], never seen before (stored until it could no longer be in the window)
 *   X-KBB-Signature  hex HMAC-SHA256(secret, timestamp."\n".nonce."\n".METHOD."\n"."/price-runner/v1/<action>"."\n".body)
 *                    (the action path, so a shop served under a base path signs the same)
 *
 * The secret is stored encrypted and made in Prices Updates -> Settings (owner only). No secret -> every request
 * refused. One answer for every refusal (401, "Not signed"), so a caller cannot learn which part was wrong. The
 * nonce is written only AFTER the signature checks out, so a stranger cannot fill the table.
 */
final class RunnerAuth
{
    public const WINDOW = 300;

    public const MAX_BODY = 262_144;

    public static function verify(Request $r): bool
    {
        $secret = PriceWatchSettings::make()->secret();
        if ($secret === null || $secret === '') {
            return false;
        }
        $ts = (string) $r->header('X-KBB-Timestamp', '');
        $nonce = (string) $r->header('X-KBB-Nonce', '');
        $sig = strtolower((string) $r->header('X-KBB-Signature', ''));
        if (! preg_match('/^\d{9,11}$/', $ts) || ! preg_match('/^[A-Za-z0-9_-]{16,64}$/', $nonce) || ! preg_match('/^[a-f0-9]{64}$/', $sig)) {
            return false;
        }
        if (abs(time() - (int) $ts) > self::WINDOW) {
            return false;
        }
        $body = (string) $r->getContent();
        if (strlen($body) > self::MAX_BODY) {
            return false;
        }
        $want = hash_hmac('sha256', self::message($ts, $nonce, $r->getMethod(), '/price-runner/v1/'.basename($r->path()), $body), $secret);
        if (! hash_equals($want, $sig)) {
            return false;
        }

        return self::useNonce($nonce);
    }

    public static function message(string $ts, string $nonce, string $method, string $path, string $body): string
    {
        return $ts."\n".$nonce."\n".strtoupper($method)."\n".$path."\n".$body;
    }

    /** True once per nonce; a replay inside the window is refused by the primary key. */
    public static function useNonce(string $nonce): bool
    {
        DB::table('price_watch_nonces')->where('expires_at', '<', now())->delete();
        try {
            DB::table('price_watch_nonces')->insert(['nonce' => $nonce, 'expires_at' => now()->addSeconds(self::WINDOW * 2 + 60)]);

            return true;
        } catch (QueryException) {
            return false;
        }
    }
}
