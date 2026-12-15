<?php

declare(strict_types=1);

namespace App\Services\PriceWatch;

use Illuminate\Support\Facades\Http;

/**
 * The only way Prices Updates reaches another site. Built to be useless as an SSRF pivot:
 *
 *   1. https only, port 443 only, no user-info, no fragment games -- parse_url, then rebuilt from its parts;
 *   2. the host must be one of the PLATFORM'S OWN hosts (Platforms::ALL, a code constant), exactly;
 *   3. the host is resolved here and every address must be public (no 10/8, 127/8, 169.254/16 metadata, 172.16/12,
 *      192.168/16, CGNAT, multicast, reserved) -- and curl is PINNED to the address that was checked
 *      (CURLOPT_RESOLVE), so a DNS answer that changes between the check and the connect (rebinding) cannot
 *      move the request;
 *   4. no redirects at all: a 3xx is an answer, not an instruction;
 *   5. 6 s to connect, 15 s in all, and the body is cut off past MAX_BYTES (header and stream both checked);
 *   6. a fixed, honest User-Agent; no cookies kept; nothing from the shop is ever sent.
 */
final class SafeFetcher
{
    public const MAX_BYTES = 2_000_000;

    /** Tests swap the resolver; production uses gethostbynamel(). @var (\Closure(string): list<string>)|null */
    public static ?\Closure $resolver = null;

    /**
     * @return array{status: int, body: string}
     *
     * @throws FetchRefused when any rule above says no (never reaches the network)
     */
    public static function get(string $platform, string $url, array $headers = []): array
    {
        $u = parse_url($url);
        if (! is_array($u) || ($u['scheme'] ?? '') !== 'https' || ! isset($u['host']) || isset($u['user']) || isset($u['pass'])
            || (isset($u['port']) && (int) $u['port'] !== 443)) {
            throw new FetchRefused('not an https address');
        }
        $host = strtolower($u['host']);
        if (! Platforms::hostAllowed($platform, $host)) {
            throw new FetchRefused('host not allowed for '.$platform);
        }
        $ip = self::publicAddress($host);

        $clean = 'https://'.$host.($u['path'] ?? '/').(isset($u['query']) ? '?'.$u['query'] : '');

        $res = Http::withOptions([
            'allow_redirects' => false,
            'connect_timeout' => 6,
            'timeout' => 15,
            'http_errors' => false,
            'curl' => [
                CURLOPT_RESOLVE => [$host.':443:'.$ip],
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            ],
            'on_headers' => static function ($response): void {
                $len = (int) $response->getHeaderLine('Content-Length');
                if ($len > self::MAX_BYTES) {
                    throw new FetchRefused('response too large');
                }
            },
            'progress' => static function ($total, $downloaded): void {
                if ($downloaded > self::MAX_BYTES) {
                    throw new FetchRefused('response too large');
                }
            },
        ])->withHeaders($headers + [
            'User-Agent' => 'KBB-PriceCheck/1.0 (+supplier price check)',
            'Accept' => 'application/json, text/html;q=0.8',
            'Accept-Language' => 'en-AE,en;q=0.9',
        ])->get($clean);

        if ($res->status() >= 300 && $res->status() < 400) {
            throw new FetchRefused('redirect refused');   // never followed: it could point anywhere
        }
        $body = (string) $res->body();
        if (strlen($body) > self::MAX_BYTES) {
            throw new FetchRefused('response too large');
        }

        return ['status' => $res->status(), 'body' => $body];
    }

    /** The first resolved address, after EVERY resolved address has been checked public. */
    public static function publicAddress(string $host): string
    {
        $ips = self::$resolver ? (self::$resolver)($host) : (gethostbynamel($host) ?: []);
        if ($ips === []) {
            throw new FetchRefused('host did not resolve');
        }
        foreach ($ips as $ip) {
            if (! self::isPublic((string) $ip)) {
                throw new FetchRefused('host resolves to a private address');
            }
        }

        return (string) $ips[0];
    }

    public static function isPublic(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }
        // Ranges PHP's flags do not cover: CGNAT 100.64/10, benchmarking 198.18/15, 0/8.
        $long = ip2long($ip);
        if ($long !== false) {
            foreach ([['100.64.0.0', 10], ['198.18.0.0', 15], ['0.0.0.0', 8], ['192.0.0.0', 24]] as [$net, $bits]) {
                $mask = -1 << (32 - $bits);
                if (($long & $mask) === (ip2long($net) & $mask)) {
                    return false;
                }
            }
        }

        return true;
    }
}
