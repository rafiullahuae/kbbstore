<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;

/**
 * /christmas-sale/ -- /super-sale/ under a Christmas title and banner.
 *
 * The owner, 9 December 2026: "duplicate page of super sale with new url
 * /christmas-sale/ and the banner will also change to christmas, page title
 * also. rest the products will remain same in both, and on updates of
 * products will remain same."
 *
 * ── THE SAME PAGE, NOT A COPY ──────────────────────────────────────────────
 *
 * The route is CollectionController::show with key `super-sale`, so the
 * products, their order, the sold-out rule, the page header and the trust
 * strip are /super-sale/'s own code reading /super-sale/'s own settings. A
 * change to the Super Sale products IS a change to this page; there is no
 * second list to drift. What differs is the title and the banner, and
 * nothing else.
 *
 * ── THE BANNER ─────────────────────────────────────────────────────────────
 *
 * `christmas_sale_banner`, one SuperSaleBanner config, cleaned and drawn by
 * SuperSaleBanner exactly as a category's is. Until the owner saves one, the
 * page draws the Super Sale banner as it stands -- pictures, coupon, gifts,
 * every style -- with its big title reading CHRISTMAS SALE. Saving the
 * Christmas banner never touches `super_sale_banner`, and the reverse.
 * Off the request's settings map: no query.
 */
final class ChristmasSale
{
    public const KEY = 'christmas_sale_banner';

    /** The route default that tells CollectionController this is the Christmas page. */
    public const VARIANT = 'christmas';

    public const PATH = '/christmas-sale/';

    /** The page's title: [English, Arabic]. */
    public const TITLE = ['Christmas Sale', 'تخفيضات الكريسماس'];

    /** The banner's big title until the owner writes his own: [English, Arabic]. */
    public const BANNER_TITLE = ['CHRISTMAS SALE', 'تخفيضات الكريسماس'];

    public static function is(?Request $request): bool
    {
        return $request !== null && $request->route()?->parameter('variant') === self::VARIANT;
    }

    public static function title(): string
    {
        return self::TITLE[Locale::current() === 'ar' ? 1 : 0];
    }

    /** The owner's own saved config, cleaned, or null when he has none. */
    public static function own(array $all): ?array
    {
        $raw = $all[self::KEY] ?? null;

        return is_array($raw) ? SuperSaleBanner::sanitize($raw, false)[0] : null;
    }

    /** What the page draws from: his own, else Super Sale's with the Christmas title. */
    public static function config(array $all): array
    {
        $own = self::own($all);
        if ($own !== null) {
            return $own;
        }

        $c = SuperSaleBanner::config($all);
        $c['title_en'] = self::BANNER_TITLE[0];
        $c['title_ar'] = self::BANNER_TITLE[1];

        return $c;
    }

    /** @return array<string,mixed>|null */
    public static function view(array $all, ?Request $request): ?array
    {
        return SuperSaleBanner::viewOf(self::config($all), $request);
    }

    /**
     * The on-page "Edit banner" context: SuperSaleBanner's own, pointed at
     * this banner and saved through the same endpoint with ?page=christmas,
     * under the same pagebanners.manage capability. Admin-only.
     */
    public static function editorContext(array $all, ?Request $request): array
    {
        $ctx = SuperSaleBanner::editorContext($all, $request);
        $ctx['config'] = SuperSaleBanner::forJson(self::config($all));
        $ctx['endpoints']['save'] .= '?page='.self::VARIANT;
        $ctx['url'] = Url::to(self::PATH);
        $ctx['url_ar'] = Url::to('/ar'.self::PATH);
        $ctx['label'] = 'Christmas Sale banner';
        // Its own unsaved draft, apart from Super Sale's. The editor accepts
        // only kbb_ssb_draft_c<n> / _b<n>; no category or brand has id 0, so
        // c0 is this page's alone and the built editor needs no change.
        $ctx['draft_key'] = 'kbb_ssb_draft_c0';

        return $ctx;
    }
}
