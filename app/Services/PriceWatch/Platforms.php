<?php

declare(strict_types=1);

namespace App\Services\PriceWatch;

/**
 * The four UAE sites the shop buys from, and the one rule per site that decides whose offer counts.
 *
 * A CODE CONSTANT ON PURPOSE. The hosts below are the SSRF allowlist (SafeFetcher refuses every other host) and
 * the place a link may point (Links::validUrl), so they cannot be a setting a compromised account could widen.
 *
 *   noon    only "Sold by noon" counts (the owner: "check the seller on noon (sold by noon)")
 *   amazon  only "Amazon" / "Amazon.ae" / "Esthetica" count ("on amazon (sold by amazon, sold by esthetica)")
 *   cw      Chemist Warehouse is the only seller on its own site
 *   aster   Aster is the only seller on its own site
 *
 * `mode` says who checks it: `server` (this shop, SafeFetcher) or `runner` (the owner's Mac: Noon and Amazon refuse
 * servers, measured 15 Dec 2026 -- Noon 502 from the cloud, Amazon's AWS WAF challenge).
 */
final class Platforms
{
    public const ALL = [
        'noon' => ['label' => 'Noon', 'short' => 'Noon', 'hosts' => ['www.noon.com', 'noon.com'], 'sellers' => ['noon'], 'self' => null, 'mode' => 'runner'],
        'amazon' => ['label' => 'Amazon', 'short' => 'Amazon', 'hosts' => ['www.amazon.ae', 'amazon.ae'], 'sellers' => ['amazon', 'amazon.ae', 'esthetica'], 'self' => null, 'mode' => 'runner'],
        'cw' => ['label' => 'Chemist Warehouse', 'short' => 'Chemist W.', 'hosts' => ['www.chemistwarehouse.ae', 'chemistwarehouse.ae'], 'sellers' => null, 'self' => 'Chemist Warehouse', 'mode' => 'server'],
        'aster' => ['label' => 'Aster', 'short' => 'Aster', 'hosts' => ['www.myaster.com', 'myaster.com', 'api.myaster.com'], 'sellers' => null, 'self' => 'Aster', 'mode' => 'server'],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::ALL);
    }

    public static function exists(?string $key): bool
    {
        return is_string($key) && isset(self::ALL[$key]);
    }

    /** @return list<string> */
    public static function serverKeys(): array
    {
        return array_keys(array_filter(self::ALL, fn ($p) => $p['mode'] === 'server'));
    }

    /** @return list<string> */
    public static function runnerKeys(): array
    {
        return array_keys(array_filter(self::ALL, fn ($p) => $p['mode'] === 'runner'));
    }

    /**
     * Whose offer counts, decided HERE and only here -- the Mac runner sends the seller's name, never a verdict.
     * A site that is its own only seller always counts. Noon / Amazon: the seller's name, lower-cased and trimmed of
     * punctuation at the ends, must be one of the accepted names exactly ("Amazon Seller Services" is not "Amazon").
     */
    public static function eligible(string $platform, ?string $seller): bool
    {
        $p = self::ALL[$platform] ?? null;
        if ($p === null) {
            return false;
        }
        if ($p['sellers'] === null) {
            return true;
        }
        $s = strtolower(trim((string) $seller, " \t\n\r\0\x0B.,:;-"));

        return $s !== '' && in_array($s, $p['sellers'], true);
    }

    /** The seller name to show for a site that is its own seller, or the name as sent (trimmed, capped). */
    public static function sellerLabel(string $platform, ?string $seller): ?string
    {
        $self = self::ALL[$platform]['self'] ?? null;
        if ($self !== null) {
            return $self;
        }
        $s = trim(preg_replace('/\s+/u', ' ', (string) $seller) ?? '');

        return $s === '' ? null : mb_substr($s, 0, 120);
    }

    /** Is $host one of this platform's hosts (exact, lower-case)? */
    public static function hostAllowed(string $platform, string $host): bool
    {
        return in_array(strtolower($host), self::ALL[$platform]['hosts'] ?? [], true);
    }
}
