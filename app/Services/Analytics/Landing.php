<?php

declare(strict_types=1);

namespace App\Services\Analytics;

use App\Services\SettingsService;
use App\Support\Url;
use Illuminate\Http\Request;

/**
 * The page a visitor LANDED on, beside the Source chip.               (Lane OLP)
 *
 * The owner, 3 December 2026: "if order is organic google, then the system
 * must show the first landing page anywhere, like on cart page, on order page
 * etc. so we can be clear that what's coming organic of ours products/pages in
 * google."
 *
 * NOTHING NEW IS RECORDED ABOUT THE SHOPPER. Lane AN's touches already carry
 * the entry page of the visit (`p`, a path cleaned by Tracker::path(): no query
 * string, no fragment, printable ASCII, 191 characters at most) -- on the
 * order in orders.src_attr, and in the session as Attribution::KEY. This class
 * only reads it back, and copies it onto the cart (carts.ct_land, beside
 * ct_src / ct_cmp) at the cart's first tracked event, the way src_channel
 * reaches the order at checkout.
 *
 * WHICH TOUCH. The landing page shown is the entry page of the touch the
 * Source chip names -- the last non-direct touch, else the first -- so
 * "Google Organic" always sits beside the page Google sent them to, never the
 * page of an earlier Instagram visit. It is shown for EVERY source (the same
 * line answers "which page did this ad land on"), not only Google.
 *
 * WHAT BECOMES A LINK. Only a same-site path: one slash, then RFC 3986 path
 * characters. A backslash is refused outright -- browsers read "/\evil.com"
 * as "//evil.com", another site -- and so is a quote or an angle bracket,
 * which Tracker::path() lets through. Anything else is not shown at all.
 */
final class Landing
{
    /** The longest label a list row prints; the full path is the link's title. */
    public const LABEL_MAX = 40;

    /** Set by the migration once carts.ct_src / ct_cmp / ct_land exist. */
    public const SCHEMA_KEY = 'cart_source_schema';

    private const SAFE = '~^/(?![/\\\\])[A-Za-z0-9\-._\~!$&()*+,;=:@%/]{0,190}$~';

    private static ?bool $ready = null;

    /** The landing path of the touch the chip names, from orders.src_attr, or null. */
    public static function fromAttr(?string $attr): ?string
    {
        if (! is_string($attr) || $attr === '' || strlen($attr) > 4000) {
            return null;
        }

        $j = json_decode($attr, true);

        if (! is_array($j)) {
            return null;
        }

        $t = is_array($j['last'] ?? null) ? $j['last'] : ($j['first'] ?? null);

        return is_array($t) && is_string($t['p'] ?? null) ? self::safe($t['p']) : null;
    }

    /**
     * This request's source and landing page, for the cart: channel, campaign
     * and path, worked out exactly as Attribution::stamp() works out the
     * order's. Null when the session holds no touches yet.
     *
     * @return array{ct_src: string, ct_cmp: ?string, ct_land: ?string}|null
     */
    public static function forCart(?Request $request): ?array
    {
        if ($request === null || ! $request->hasSession()) {
            return null;
        }

        $cols = Attribution::columns($request->session()->get(Attribution::KEY));

        if ($cols === null) {
            return null;
        }

        return [
            'ct_src' => $cols['src_channel'],
            'ct_cmp' => $cols['src_campaign'],
            'ct_land' => self::fromAttr($cols['src_attr']),
        ];
    }

    /** The path when it may become a same-site href, else null. */
    public static function safe(?string $path): ?string
    {
        return is_string($path) && preg_match(self::SAFE, $path) === 1 ? $path : null;
    }

    /**
     * What a screen prints: the path, a short readable label and the link.
     * Allowlisted: these three keys and nothing else leave the server.
     *
     * @return array{path: string, label: string, href: string}|null
     */
    public static function out(?string $path): ?array
    {
        $path = self::safe($path);

        if ($path === null) {
            return null;
        }

        return ['path' => $path, 'label' => self::label($path), 'href' => Url::base().$path];
    }

    /** "/product/anua-heartleaf-77-soothing-toner/" -> "/product/anua-heartleaf-77-soothing-to…/". */
    public static function label(string $path): string
    {
        $text = mb_scrub(rawurldecode($path), 'UTF-8');
        $text = (string) preg_replace('/[\p{C}]/u', '', $text);

        if (mb_strlen($text) <= self::LABEL_MAX) {
            return $text;
        }

        $slash = str_ends_with($text, '/');

        return mb_substr($text, 0, self::LABEL_MAX - ($slash ? 2 : 1)).'…'.($slash ? '/' : '');
    }

    /** Whether carts carry the columns yet: from the settings map the request already holds, never the schema. */
    public static function ready(): bool
    {
        try {
            return self::$ready ??= (string) app(SettingsService::class)->get(self::SCHEMA_KEY, '') === '1';
        } catch (\Throwable) {
            return false;
        }
    }

    /** For the tests, which migrate between cases. */
    public static function forgetReady(): void
    {
        self::$ready = null;
    }
}
