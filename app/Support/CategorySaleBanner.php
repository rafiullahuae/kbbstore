<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Category;
use Illuminate\Http\Request;

/**
 * The live Super Sale banner, gifts strip included, on a CATEGORY page.
 *                                                                  (Lane MCB)
 *
 * The owner, 7 December: "i need the medicube banner, same like we have on
 * super sale page, along with the gifts strip. for this page:
 * /collections/medicube/".
 *
 * ── ONE BANNER, ONE CODE PATH ───────────────────────────────────────────────
 *
 * Nothing here draws or cleans anything of its own. A category's config IS a
 * SuperSaleBanner config: cleaned by SuperSaleBanner::sanitize(), drawn by
 * SuperSaleBanner::viewOf() through partials/super-sale-banner.blade.php with
 * the same constant stylesheet, the same templates (SaleTemplates), the same
 * FreeGifts gift circles and the same on-page "Edit banner" editor. What this
 * class adds is WHERE the config lives and which page shows it.
 *
 * ── ITS OWN ROW, KEYED BY CATEGORY ID ───────────────────────────────────────
 *
 * `category_sale_banners` = [<category id> => config], one autoloaded row
 * read off SettingsService::all() -- the request's one settings map -- so a
 * category page pays NO query for it, and the same nothing for one banner or
 * a hundred. Keyed by id, not slug, so renaming a category keeps its banner.
 * A category with no entry draws exactly the page it drew before: view()
 * answers null before it touches anything else. Not `super_sale_banner`, so
 * /super-sale/'s banner and every save of it are untouched.
 *
 * ── WHAT IT REPLACES ON THE PAGE ────────────────────────────────────────────
 *
 * As on /super-sale/, where the banner takes the header picture's place, a
 * category's sale banner takes the place of the category's picture header
 * (the category banner panel, the title header, the Catalog banner) under
 * the breadcrumb. The page's <h1> stays -- the category's name, clipped to a
 * pixel because the banner carries the visible title, exactly as /super-
 * sale/'s own heading is (kbb-ph-v). A category whose "Edit header" panel
 * chose the custom header area keeps that area and draws no sale banner.
 *
 * ── RULE 5 ──────────────────────────────────────────────────────────────────
 *
 * CSS is a constant. Every stored value goes through SuperSaleBanner::
 * sanitize() on save (strict) and on read (lenient). Save is POST
 * /admin-api/page-banners?category=<id> under `pagebanners.manage`, the
 * same capability as the Super Sale banner (PageBannersApiController).
 */
final class CategorySaleBanner
{
    public const KEY = 'category_sale_banners';

    /**
     * (Lane MCC) Medicube's own pictures: the latest Medicube products spread
     * on a transparent ground, no arch or box (the owner: "just spread the
     * products in beautiful style"). Slot => file: the phone's (760 x 900),
     * the computer's "Rectangle design" spread (1760 x 400), and each mirrored
     * for Arabic so the products stand on the side away from the words.
     * Shipped in resources/banners/ and copied to the web root's
     * uploads/appearance/ by migration 2028_03_05_100000, which also makes
     * their img-cache copies.
     */
    public const MEDICUBE_PICTURES = [
        'model' => 'kbb-medicube-banner.webp',
        'model_ar' => 'kbb-medicube-banner-ar.webp',
        'model_d' => 'kbb-medicube-banner-wide.webp',
        'model_d_ar' => 'kbb-medicube-banner-wide-ar.webp',
    ];

    /** The most categories that may carry a sale banner of their own. */
    public const MAX = 200;

    /**
     * The only bytes this adds to a page: the banner's room in the listing's
     * column, and the page's heading clipped to a pixel (still the document's
     * <h1> for search and screen readers). A constant.
     */
    public const CSS = '.kbb-csbw{margin:2px 0 18px}.kbb-csbw>.kbb-ssb{margin:0}'
        .'.kbb-csb-h{position:absolute;width:1px;height:1px;margin:-1px;padding:0;border:0;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap}'
        .'@media (max-width:900px){.kbb-csbw{margin:0 0 12px}}';

    /** Every stored entry, as stored: [id => raw config]. Read off the settings map: no query. */
    public static function stored(array $all): array
    {
        return self::storedUnder($all, self::KEY);
    }

    /**
     * (Lane MBB) The same reading for any id-keyed sale-banner row -- here
     * `category_sale_banners`, and BrandSaleBanner's `brand_sale_banners`.
     * Only positive integer ids with an array config survive.
     *
     * @return array<int,array>
     */
    public static function storedUnder(array $all, string $key): array
    {
        $raw = $all[$key] ?? null;
        if (! is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $id => $cfg) {
            if (is_array($cfg) && preg_match('/^[1-9]\d{0,9}$/', (string) $id) === 1) {
                $out[(int) $id] = $cfg;
            }
        }

        return $out;
    }

    /** One category's config, cleaned, or null when it has none. */
    public static function config(array $all, int $id): ?array
    {
        $raw = self::stored($all)[$id] ?? null;

        return $raw === null ? null : SuperSaleBanner::sanitize($raw, false)[0];
    }

    /**
     * What a category page draws, or null for "the page as it was". Null for
     * every category with no entry, and for one switched off.
     *
     * @return array<string,mixed>|null
     */
    public static function view(array $all, Category $category, ?Request $request): ?array
    {
        $c = self::config($all, (int) $category->getKey());

        return $c === null ? null : SuperSaleBanner::viewOf($c, $request);
    }

    /**
     * The on-page editor's context for one category: SuperSaleBanner's own
     * (the same spec, templates, gifts and pictures), pointed at this
     * category's config, page and save address. Admin-only; never in a page.
     */
    public static function editorContext(array $all, Category $category, ?Request $request): array
    {
        $id = (int) $category->getKey();
        $name = trim((string) $category->getAttribute('name'));
        $ctx = SuperSaleBanner::editorContext($all, $request);
        $own = self::config($all, $id);

        $ctx['config'] = SuperSaleBanner::forJson($own ?? SuperSaleBanner::defaults());
        // The Super Sale banner's own save address (no new endpoint), naming the category.
        $ctx['endpoints']['save'] .= '?category='.$id;
        $path = UrlScheme::collection(CategoryPath::canonicalPath($category));
        $ctx['url'] = Url::to($path);
        $ctx['url_ar'] = Url::to('/ar'.$path);
        $ctx['target'] = ['kind' => 'category', 'id' => $id, 'name' => $name, 'own' => $own !== null];
        $ctx['label'] = ($name !== '' ? $name : 'Category').' sale banner';
        $ctx['draft_key'] = 'kbb_ssb_draft_c'.$id;
        // Where the preview goes when the page drew no banner: after the
        // category's breadcrumb, where the server draws it.
        $ctx['anchor'] = '.wrap > nav.crumb';

        return $ctx;
    }

    /**
     * Pages → Page banners → Super Sale banner's list of the categories that
     * carry one: id, name, address, on. One query, on that admin screen only.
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
        $cats = Category::query()->whereKey(array_keys($stored))->get();
        foreach ($cats as $cat) {
            $c = SuperSaleBanner::sanitize($stored[(int) $cat->getKey()], false)[0];
            $out[] = [
                'id' => (int) $cat->getKey(),
                'name' => (string) $cat->getAttribute('name'),
                'url' => CategoryPath::url(CategoryPath::canonicalPath($cat)),
                'on' => (bool) $c['on'],
                'template' => (string) (SaleTemplates::TEMPLATES[$c['template']][0] ?? $c['template']),
            ];
        }
        usort($out, static fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

        return $out;
    }

    /**
     * The categories that could be given one: [id, name] of every category
     * without an entry, by name. One query, on the admin screen only.
     *
     * @return list<array{id:int,name:string}>
     */
    public static function addable(array $all): array
    {
        $have = array_keys(self::stored($all));

        return Category::query()
            ->when($have !== [], static fn ($q) => $q->whereKeyNot($have))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn (Category $c): array => ['id' => (int) $c->getKey(), 'name' => (string) $c->getAttribute('name')])
            ->values()
            ->all();
    }
}
