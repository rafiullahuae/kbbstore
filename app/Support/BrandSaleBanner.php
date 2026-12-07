<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Brand;
use Illuminate\Http\Request;

/**
 * The live Super Sale banner, gifts strip included, on a BRAND page.
 *                                                                  (Lane MBB)
 *
 * The owner, 7 December: "i need the same banner on
 * https://kbeautybliss.com/brands/medicube/ medicube brand too." -- the
 * Medicube banner he approved for /collections/medicube/ (CategorySaleBanner).
 *
 * CategorySaleBanner's twin, keyed by BRAND id in its own row,
 * `brand_sale_banners` = [<brand id> => config], read off the request's one
 * settings map (SettingsService::all()): no query for it, one banner or a
 * hundred. Nothing here draws or cleans anything of its own -- a brand's
 * config IS a SuperSaleBanner config, cleaned by SuperSaleBanner::sanitize(),
 * drawn by SuperSaleBanner::viewOf() through partials/super-sale-banner, with
 * CategorySaleBanner::CSS for its room on the page. A brand with no entry
 * draws exactly the page it drew before: view() answers null first.
 *
 * On the page it takes the brand header's place (the panel, the compact or
 * classic hero, the page banner, the title header) under the breadcrumb; the
 * brand's <h1> stays, clipped to a pixel, as on the category page.
 *
 * Rule 5: CSS is a constant; save is POST /admin-api/page-banners?brand=<id>
 * under `pagebanners.manage` (PageBannersApiController), strict sanitize on
 * save, lenient on read.
 */
final class BrandSaleBanner
{
    public const KEY = 'brand_sale_banners';

    /** The most brands that may carry a sale banner of their own. */
    public const MAX = 200;

    /** @return array<int,array> Every stored entry, as stored. No query. */
    public static function stored(array $all): array
    {
        return CategorySaleBanner::storedUnder($all, self::KEY);
    }

    /** One brand's config, cleaned, or null when it has none. */
    public static function config(array $all, int $id): ?array
    {
        $raw = self::stored($all)[$id] ?? null;

        return $raw === null ? null : SuperSaleBanner::sanitize($raw, false)[0];
    }

    /**
     * What a brand page draws, or null for "the page as it was": every brand
     * with no entry, and one switched off.
     *
     * @return array<string,mixed>|null
     */
    public static function view(array $all, Brand $brand, ?Request $request): ?array
    {
        $c = self::config($all, (int) $brand->getKey());

        return $c === null ? null : SuperSaleBanner::viewOf($c, $request);
    }

    /**
     * The on-page editor's context for one brand: SuperSaleBanner's own,
     * pointed at this brand's config, page and save address. Admin-only.
     */
    public static function editorContext(array $all, Brand $brand, ?Request $request): array
    {
        $id = (int) $brand->getKey();
        $name = trim((string) $brand->getAttribute('name'));
        $ctx = SuperSaleBanner::editorContext($all, $request);
        $own = self::config($all, $id);

        $ctx['config'] = SuperSaleBanner::forJson($own ?? SuperSaleBanner::defaults());
        $ctx['endpoints']['save'] .= '?brand='.$id;
        $path = UrlScheme::brand((string) $brand->getAttribute('slug'));
        $ctx['url'] = Url::to($path);
        $ctx['url_ar'] = Url::to('/ar'.$path);
        $ctx['target'] = ['kind' => 'brand', 'id' => $id, 'name' => $name, 'own' => $own !== null];
        $ctx['label'] = ($name !== '' ? $name : 'Brand').' sale banner';
        $ctx['draft_key'] = 'kbb_ssb_draft_b'.$id;
        // With the banner off, the preview goes where the server draws it:
        // after the brand's breadcrumb.
        $ctx['anchor'] = '.brw > nav.brw-crumb';

        return $ctx;
    }

    /**
     * Pages → Page banners → Super Sale banner → Brand sale banners: id,
     * name, address, on. One query, on that admin screen only.
     *
     * @return list<array{id:int,name:string,url:string,on:bool,template:string}>
     */
    public static function listing(array $all): array
    {
        $stored = self::stored($all);
        if ($stored === []) {
            return [];
        }

        $out = [];
        foreach (Brand::query()->whereKey(array_keys($stored))->get(['id', 'name', 'slug']) as $brand) {
            $c = SuperSaleBanner::sanitize($stored[(int) $brand->getKey()], false)[0];
            $out[] = [
                'id' => (int) $brand->getKey(),
                'name' => (string) $brand->getAttribute('name'),
                'url' => Url::to(UrlScheme::brand((string) $brand->getAttribute('slug'))),
                'on' => (bool) $c['on'],
                'template' => (string) (SaleTemplates::TEMPLATES[$c['template']][0] ?? $c['template']),
            ];
        }
        usort($out, static fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

        return $out;
    }

    /**
     * The brands that could be given one: [id, name] of every brand without
     * an entry, by name. One query, on the admin screen only.
     *
     * @return list<array{id:int,name:string}>
     */
    public static function addable(array $all): array
    {
        $have = array_keys(self::stored($all));

        return Brand::query()
            ->when($have !== [], static fn ($q) => $q->whereKeyNot($have))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn (Brand $b): array => ['id' => (int) $b->getKey(), 'name' => (string) $b->getAttribute('name')])
            ->values()
            ->all();
    }
}
