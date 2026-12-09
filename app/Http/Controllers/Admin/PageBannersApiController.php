<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Media;
use App\Models\Product;
use App\Services\PageBanners;
use App\Services\SettingsService;
use App\Support\SuperSale;
use App\Support\SuperSaleBanner;
use App\Support\Url;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pages → Page banners. (Lane SS)
 *
 *   GET  /admin-api/page-banners   the library, which page shows which, and
 *                                  the Super Sale product source
 *   POST /admin-api/page-banners   save all three, all or nothing
 *
 * Both behind `pagebanners.manage` (AdminCapabilities), which fails closed:
 * a role without it gets a 403 before this class is constructed.
 */
class PageBannersApiController extends Controller
{
    public function __construct(private PageBanners $banners, private SettingsService $settings) {}

    public function show(): JsonResponse
    {
        return response()->json($this->payload());
    }

    public function save(Request $request): JsonResponse
    {
        // (Lane SSB) The on-page "Edit banner" saves the Super Sale banner
        // alone, through this same endpoint and capability.
        if (! $request->exists('banners') && $request->exists('super_sale_banner')) {
            // (Lane MCB) ?category=<id>: that category's own sale banner, from
            // the same editor on its page. Same capability, same cleaner.
            if ($request->query->has('category')) {
                return $this->saveCategorySaleBanner($request);
            }
            // (Lane MBB) ?brand=<id>: that brand's own sale banner, the same way.
            if ($request->query->has('brand')) {
                return $this->saveBrandSaleBanner($request);
            }
            // ?page=christmas: /christmas-sale/'s own banner (App\Support\ChristmasSale).
            if ($request->query->has('page')) {
                return $this->saveChristmasSaleBanner($request);
            }

            return $this->saveSaleBanner($request);
        }

        $data = $request->validate([
            'banners' => ['present', 'array'],
            'assign' => ['present', 'array'],
            'super_sale_source' => ['required', 'string', 'max:40'],
            // (Lane SSB) The live Super Sale banner. Optional, so a screen
            // that predates it still saves what it always saved.
            'super_sale_banner' => ['sometimes', 'array'],
        ]);

        $source = $data['super_sale_source'];
        $sourceOk = isset(SuperSale::OPTIONS[$source])
            || (preg_match('/^category:([1-9]\d{0,9})$/', $source, $m) === 1
                && Category::query()->whereKey((int) $m[1])->exists());

        $in = ['banners' => $this->withSizes($data['banners']), 'assign' => $data['assign']];
        [, $rejected] = PageBanners::sanitize($in, true);

        if (! $sourceOk) {
            $rejected['super_sale_source'] = 'Super Sale products';
        }

        $saleBanner = null;
        if (array_key_exists('super_sale_banner', $data)) {
            [$saleBanner, $bannerRejected] = $this->cleanSaleBanner($data['super_sale_banner']);
            $rejected += $bannerRejected;
        }

        if ($rejected !== []) {
            return response()->json([
                'ok' => false,
                'error' => 'Not saved — check: '.implode(', ', array_unique(array_values($rejected))),
                'rejected' => array_keys($rejected),
            ], 422);
        }

        $this->banners->save($in);
        $this->settings->set(SuperSale::KEY, $source);
        if ($saleBanner !== null) {
            $this->settings->set(SuperSaleBanner::KEY, $saleBanner);
        }

        return response()->json(['ok' => true] + $this->payload());
    }

    /**
     * Each picture's own width and height, read off the Media Library row it
     * came from, so the page can reserve the box before the bytes arrive. A
     * picture not in the library (a pasted address) simply has none, and the
     * page draws it without — it shifts once, it does not break. At most one
     * query per picture, and only on save.
     */
    private function withSizes(array $banners): array
    {
        foreach ($banners as $n => $b) {
            if (! is_array($b)) {
                continue;
            }
            foreach (['d', 'm'] as $dev) {
                $banners[$n]['w_'.$dev] = null;
                $banners[$n]['h_'.$dev] = null;
                $url = trim((string) ($b['img_'.$dev] ?? ''));
                if ($url === '' || strlen($url) > 500) {
                    continue;
                }
                $path = (string) parse_url($url, PHP_URL_PATH);
                $candidates = [];
                foreach (['/wp-content/uploads/', '/uploads/'] as $root) {
                    $at = strpos($path, $root);
                    if ($at !== false) {
                        $rest = substr($path, $at + strlen($root));
                        $candidates[] = $rest;
                        $candidates[] = ltrim($root, '/').$rest;
                        $candidates[] = $root.$rest;
                        break;
                    }
                }
                if ($candidates === []) {
                    continue;
                }
                $media = Media::query()->whereIn('path', $candidates)->first(['path', 'width', 'height']);
                if ($media && $media->width && $media->height && $media->url() === $url) {
                    $banners[$n]['w_'.$dev] = (int) $media->width;
                    $banners[$n]['h_'.$dev] = (int) $media->height;
                }
            }
        }

        return $banners;
    }

    private function payload(): array
    {
        $this->banners->forget();
        $all = $this->banners->all();

        // A content page by its own title, where it has one: one query.
        $keys = PageBanners::pageKeys();
        $titles = \App\Models\Page::query()
            ->whereIn('slug', array_map(static fn ($k) => substr($k, 5), array_filter(array_keys($keys), static fn ($k) => str_starts_with($k, 'page:'))))
            ->pluck('title', 'slug');

        $pages = [];
        foreach ($keys as $key => [$label, $path]) {
            $title = str_starts_with($key, 'page:') ? trim(html_entity_decode(strip_tags((string) ($titles[substr($key, 5)] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
            $pages[] = ['key' => $key, 'label' => $title !== '' ? $title : $label, 'path' => $path, 'url' => Url::to($path)];
        }

        $numbers = [];
        foreach (PageBanners::NUMBERS as $k => [$min, $max, $default, $label]) {
            $numbers[] = ['key' => $k, 'min' => $min, 'max' => $max, 'default' => $default, 'label' => $label];
        }
        $colours = [];
        foreach (PageBanners::COLOURS as $k => [$default, $label]) {
            $colours[] = ['key' => $k, 'default' => $default, 'label' => $label];
        }

        return [
            'banners' => $all['banners'],
            'assign' => (object) $all['assign'],
            'pages' => $pages,
            'numbers' => $numbers,
            'colours' => $colours,
            'blank' => PageBanners::blank('new', 'New banner'),
            'limits' => ['banners' => PageBanners::MAX_BANNERS, 'items' => PageBanners::MAX_ITEMS, 'text' => PageBanners::MAX_TEXT],
            'breakpoint' => PageBanners::BREAKPOINT,
            'css' => PageBanners::CSS,
            'icon' => PageBanners::ICON,
            // Strip item device choice (Lane PH): value => label.
            'devices' => array_map(static fn (string $v, string $l): array => ['value' => $v, 'label' => $l], array_keys(PageBanners::DEVICES), PageBanners::DEVICES),
            'super_sale' => $this->superSale(),
            'sale_banner' => $this->saleBanner(),
            // (Lane MCB) Which categories carry a sale banner of their own:
            // one query, on this screen only.
            'category_sale_banners' => \App\Support\CategorySaleBanner::listing($this->settings->all()),
            'category_sale_addable' => \App\Support\CategorySaleBanner::addable($this->settings->all()),
            // (Lane MBB) The same for brands: one query each, this screen only.
            'brand_sale_banners' => \App\Support\BrandSaleBanner::listing($this->settings->all()),
            'brand_sale_addable' => \App\Support\BrandSaleBanner::addable($this->settings->all()),
        ];
    }

    /**
     * (Lane SSB) Pages → Page banners → Super Sale banner: the stored config,
     * the words' labels and defaults, and which gifts the row can show -- the
     * compiled ranges (a settings row already loaded: no query).
     */
    /**
     * (Lane SSB) POST /admin-api/page-banners with only `super_sale_banner`:
     * the on-page editor's Save. All or nothing, like the screen's.
     */
    private function saveSaleBanner(Request $request): JsonResponse
    {
        $data = $request->validate(['super_sale_banner' => ['required', 'array']]);
        [$clean, $rejected] = $this->cleanSaleBanner($data['super_sale_banner']);

        if ($rejected !== []) {
            return response()->json([
                'ok' => false,
                'error' => 'Not saved — check: '.implode(', ', array_unique(array_values($rejected))),
                'message' => 'Not saved — check: '.implode(', ', array_unique(array_values($rejected))),
                'rejected' => array_keys($rejected),
            ], 422);
        }

        $this->settings->set(SuperSaleBanner::KEY, $clean);

        return response()->json(['ok' => true, 'sale_banner' => $this->saleBanner()]);
    }

    /**
     * POST /admin-api/page-banners?page=christmas with only `super_sale_banner`:
     * /christmas-sale/'s banner, saved into `christmas_sale_banner` and nowhere
     * else. Any other ?page= is refused and nothing is written.
     */
    private function saveChristmasSaleBanner(Request $request): JsonResponse
    {
        if ($request->query('page') !== \App\Support\ChristmasSale::VARIANT) {
            return response()->json(['ok' => false, 'error' => 'Unknown page.', 'message' => 'Unknown page.'], 422);
        }

        $data = $request->validate(['super_sale_banner' => ['required', 'array']]);
        [$clean, $rejected] = $this->cleanSaleBanner($data['super_sale_banner'], 'Sale banner');

        if ($rejected !== []) {
            return response()->json([
                'ok' => false,
                'error' => 'Not saved — check: '.implode(', ', array_unique(array_values($rejected))),
                'message' => 'Not saved — check: '.implode(', ', array_unique(array_values($rejected))),
                'rejected' => array_keys($rejected),
            ], 422);
        }

        $this->settings->set(\App\Support\ChristmasSale::KEY, $clean);

        return response()->json([
            'ok' => true,
            'sale_banner' => \App\Support\ChristmasSale::editorContext($this->settings->all(), $request),
        ]);
    }

    /**
     * (Lane MCB) POST /admin-api/page-banners?category=<id> with only
     * `super_sale_banner`: one category's sale banner (App\Support\
     * CategorySaleBanner), saved into `category_sale_banners` under that id
     * and no other. All or nothing, and every check the Super Sale banner's
     * save makes. A category that does not exist, a malformed id, or one more
     * category than CategorySaleBanner::MAX is refused and nothing is written.
     */
    private function saveCategorySaleBanner(Request $request): JsonResponse
    {
        $raw = $request->query('category');
        $category = is_string($raw) && preg_match('/^[1-9]\d{0,9}$/', $raw) === 1
            ? Category::query()->find((int) $raw)
            : null;

        if (! $category instanceof Category) {
            return response()->json(['ok' => false, 'error' => 'Unknown category.', 'message' => 'Unknown category.'], 422);
        }

        $data = $request->validate(['super_sale_banner' => ['required', 'array']]);
        [$clean, $rejected] = $this->cleanSaleBanner($data['super_sale_banner'], 'Sale banner');

        $id = (int) $category->getKey();
        $all = $this->settings->all();
        $map = \App\Support\CategorySaleBanner::stored($all);

        if (! isset($map[$id]) && count($map) >= \App\Support\CategorySaleBanner::MAX) {
            $rejected['category'] = 'at most '.\App\Support\CategorySaleBanner::MAX.' categories can have a sale banner';
        }

        if ($rejected !== []) {
            return response()->json([
                'ok' => false,
                'error' => 'Not saved — check: '.implode(', ', array_unique(array_values($rejected))),
                'message' => 'Not saved — check: '.implode(', ', array_unique(array_values($rejected))),
                'rejected' => array_keys($rejected),
            ], 422);
        }

        $map[$id] = $clean;
        ksort($map);
        $this->settings->set(\App\Support\CategorySaleBanner::KEY, $map);

        return response()->json([
            'ok' => true,
            'sale_banner' => \App\Support\CategorySaleBanner::editorContext($this->settings->all(), $category, $request),
        ]);
    }

    /**
     * (Lane MBB) POST /admin-api/page-banners?brand=<id> with only
     * `super_sale_banner`: one brand's sale banner (App\Support\
     * BrandSaleBanner), saved into `brand_sale_banners` under that id and no
     * other. Every check the category save makes: a brand that does not
     * exist, a malformed id, or one more brand than BrandSaleBanner::MAX is
     * refused and nothing is written.
     */
    private function saveBrandSaleBanner(Request $request): JsonResponse
    {
        $raw = $request->query('brand');
        $brand = is_string($raw) && preg_match('/^[1-9]\d{0,9}$/', $raw) === 1
            ? \App\Models\Brand::query()->find((int) $raw)
            : null;

        if (! $brand instanceof \App\Models\Brand) {
            return response()->json(['ok' => false, 'error' => 'Unknown brand.', 'message' => 'Unknown brand.'], 422);
        }

        $data = $request->validate(['super_sale_banner' => ['required', 'array']]);
        [$clean, $rejected] = $this->cleanSaleBanner($data['super_sale_banner'], 'Sale banner');

        $id = (int) $brand->getKey();
        $map = \App\Support\BrandSaleBanner::stored($this->settings->all());

        if (! isset($map[$id]) && count($map) >= \App\Support\BrandSaleBanner::MAX) {
            $rejected['brand'] = 'at most '.\App\Support\BrandSaleBanner::MAX.' brands can have a sale banner';
        }

        if ($rejected !== []) {
            return response()->json([
                'ok' => false,
                'error' => 'Not saved — check: '.implode(', ', array_unique(array_values($rejected))),
                'message' => 'Not saved — check: '.implode(', ', array_unique(array_values($rejected))),
                'rejected' => array_keys($rejected),
            ], 422);
        }

        $map[$id] = $clean;
        ksort($map);
        $this->settings->set(\App\Support\BrandSaleBanner::KEY, $map);

        return response()->json([
            'ok' => true,
            'sale_banner' => \App\Support\BrandSaleBanner::editorContext($this->settings->all(), $brand, $request),
        ]);
    }

    /**
     * The banner as it will be stored, and what was refused. Two checks only
     * the server can make, both on save so the page spends nothing on them:
     * the coupon code must be one of this shop's coupons (a public page never
     * offers a code the shop has not got -- PublicPagesQuoteRealPricesTest),
     * and each picture's transparency is read from its file
     * (SuperSaleBanner::hasAlpha()); a flag the browser sent is never kept.
     *
     * @return array{0: array, 1: array<string,string>}
     */
    private function cleanSaleBanner(array $in, string $name = 'Super Sale banner'): array
    {
        [$clean, $bad] = SuperSaleBanner::sanitize($in, true);
        $rejected = [];
        foreach ($bad as $k => $label) {
            $rejected['super_sale_banner.'.$k] = $name.': '.$label;
        }

        if ($clean['code'] !== '' && ! \App\Models\Coupon::query()->code($clean['code'])->exists()) {
            $rejected['super_sale_banner.code'] = $name.': coupon code '.$clean['code'].' is not one of this shop\'s coupons';
        }

        $clean['alpha'] = [];
        foreach (SuperSaleBanner::SLOTS as $slot => $_) {
            if ($clean[$slot] !== '' && SuperSaleBanner::hasAlpha($clean[$slot])) {
                $clean['alpha'][$slot] = true;
            }
        }

        return [$clean, $rejected];
    }

    private function saleBanner(): array
    {
        return SuperSaleBanner::editorContext($this->settings->all(), request());
    }

    /**
     * Copy /super-sale/'s order from the old site, or forget the copy.
     * Body: {"action":"copy"} or {"action":"clear"}. The URL is a constant in
     * SuperSaleOrder; nothing in the request is fetched.
     */
    public function superSaleOrder(Request $request): JsonResponse
    {
        $action = $request->input('action');

        if ($action === 'clear') {
            \App\Support\SuperSaleOrder::clear($this->settings);

            return response()->json(['ok' => true, 'super_sale' => $this->superSale()]);
        }

        if ($action !== 'copy') {
            return response()->json(['message' => 'Unknown action.'], 422);
        }

        @set_time_limit(90);
        $got = \App\Support\SuperSaleOrder::fetchSlugs();

        if ($got['slugs'] === []) {
            return response()->json(['message' => $got['error'] ?? 'No products were found on '.\App\Support\SuperSaleOrder::SOURCE.'.'], 422);
        }

        $stored = \App\Support\SuperSaleOrder::store($this->settings, $got['slugs']);

        return response()->json([
            'ok' => true,
            'copied' => $stored['count'],
            'pages' => $got['pages'],
            'missing' => array_slice($stored['missing'], 0, 40),
            'super_sale' => $this->superSale(),
        ]);
    }

    /** The source select, and what it resolves to on this shop right now. */
    private function superSale(): array
    {
        $source = SuperSale::source($this->settings);
        $categories = Category::query()->orderBy('name')->get(['id', 'name', 'slug']);

        $options = [];
        foreach (SuperSale::OPTIONS as $value => $label) {
            $options[] = ['value' => $value, 'label' => $label];
        }
        foreach ($categories as $c) {
            $options[] = ['value' => 'category:'.$c->id, 'label' => 'Category: '.$c->name];
        }

        $campaign = SuperSale::campaign($this->settings);
        $count = $campaign === null ? 0 : SuperSale::apply(Product::query()->visible(), $campaign)->reorder()->count();
        $found = $campaign === null || ($campaign[0] === 'slug'
            ? $categories->contains('slug', SuperSale::CATEGORY_SLUG)
            : $categories->contains('id', $campaign[1]));

        return [
            'source' => $source,
            'options' => $options,
            'category_found' => $found,
            'products' => $count,
            'falls_back' => $campaign !== null && $count === 0,
            'copied' => \App\Support\SuperSaleOrder::summary($this->settings),
        ];
    }
}
