<?php

use App\Http\Controllers\Store\PageController;
use App\Http\Controllers\Store\SeoFilesController;
use Illuminate\Support\Facades\Route;

/*
|------------------------------------------------------------------------------
| Admin path
|------------------------------------------------------------------------------
|
| Set KBB_ADMIN_PATH in .env. Named routes (admin.login, admin.updates, ...) are
| unchanged, so every redirect and link keeps working wherever the path points.
|
*/
$adminPath = \App\Services\AdminPathService::current();

// The old paths return 404 rather than redirect: a redirect would announce where
// the admin moved to, which defeats the point of moving it.
if ($adminPath !== 'admin') {
    Route::any('/admin/{any?}', fn () => abort(404))->where('any', '.*');
}


// Storefront — each page is your finalized design, served verbatim.
/*
 * THE THREE CRAWL FILES, WITHOUT A SESSION.
 *
 * They carry no per-visitor content, yet the `web` group bound a session to
 * each one and sent two Set-Cookie headers back, which makes them
 * uncacheable by anything in front of this host. Dropping the five
 * cookie/session classes is what lets SeoFilesController::publiclyCacheable()
 * set its header -- it emits nothing while $request->hasSession(), so the
 * header can never appear beside a Set-Cookie.
 *
 * NOT withoutMiddleware(['web']): that would take NoIndexStaging with it and
 * strip X-Robots-Tag: noindex off a staging sitemap. SecurityHeaders,
 * NoIndexStaging and CacheHeaders all stay.
 */
Route::withoutMiddleware(SeoFilesController::STATELESS)->group(function () {
    Route::get('/sitemap.xml', [SeoFilesController::class, 'sitemap']);
    Route::get('/robots.txt',  [SeoFilesController::class, 'robots']);
    Route::get('/llms.txt',    [SeoFilesController::class, 'llms']);

    // The Google Merchant Center product feed (Lane SEO): /feeds/google-merchant.xml,
    // machine-read like the three files above. Growth & Marketing -> Google Shopping feed.
    require __DIR__.'/merchant-feed.php';

    // Meta and TikTok catalog feeds (Lane MP): /feeds/meta-catalog.xml and
    // /feeds/tiktok-catalog.xml, the Google feed's builder with the ids the pixels send.
    require __DIR__.'/marketing-catalog-feeds.php';
    require __DIR__.'/autopilot-api.php';

    // Prices Updates: the owner's Mac runner for Noon and Amazon, HMAC-signed (Lane PRICES).
    require __DIR__.'/price-runner.php';

    // Store -> SEO Desk: Claude sends its weekly round with the owner's key; it only ever waits for him.
    require __DIR__.'/seo-desk-api.php';

    /*
     * The fourth document of the same kind (Lane WAL): Apple's domain
     * association file, machine-read, no session and no per-visitor content.
     * Apple Pay draws no sheet on a domain Apple has not verified, and
     * verification is one GET of this path.
     */
    require __DIR__.'/wallet-domain.php';

    // The shop as a Home Screen app (Lane PW): manifest, service worker,
    // icons and offline page. Stateless for the same reason as the files
    // above: public, identical for everybody, never a Set-Cookie.
    require __DIR__.'/site-app.php';
});
Route::get('/{key}.txt', [SeoFilesController::class, 'indexNowKeyFile'])
    ->where('key', '[a-zA-Z0-9\-]{8,128}');
// Home — server-rendered. The original page fetched /api/products from the
// browser, which 404s under a subdirectory, and kept its cart in a JavaScript
// array, which is why the header badge moved while the server saw nothing.
Route::get('/', \App\Http\Controllers\Store\HomeController::class)->name('home');

// Newsletter. Kept at /api/subscribe: the layout already publishes that path as
// KBB.routes.subscribe, and the homepage form was the thing pointing elsewhere.
// The second route is the address the form used to post to, so any cached page
// still holding it lands somewhere real instead of on a 404.
// Throttled because the handler answers differently for an address already on
// the list ('nl_duplicate') than for a new one ('nl_success'), which makes an
// unlimited public POST a newsletter-membership oracle — and, separately,
// an unlimited way to fill the subscribers table. 10/minute is far above any
// real signup rate and well below a useful enumeration rate.
Route::post('/api/subscribe', [\App\Http\Controllers\Store\SubscribeController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('subscribe');
Route::post('/subscribe', [\App\Http\Controllers\Store\SubscribeController::class, 'store'])
    ->middleware('throttle:10,1');
// Shop — server-rendered with real URLs per the URL Contract (Phase 2).
// /shop/page/2/ pagination, ?filter_brands=, ?orderby= all preserved.
// URL Contract U-07: /shop/page/2/ is indexed on the live site. The theme
// paginates with ?paged=, so this preserves the old address with a 301 rather
// than passing the page number in as a category slug.
Route::get('/shop/page/{page}', function (int $page) {
    return redirect(\App\Support\Url::redirect('/shop/') . ($page > 1 ? '?paged=' . $page : ''), 301);
})->whereNumber('page')->name('shop.page');
// Curated listings. These are the header links that had no route at all.
Route::get('/new-in', [\App\Http\Controllers\Store\CollectionController::class, 'show'])
    ->defaults('key', 'new-in')->name('collection.new');
Route::get('/best-sellers', [\App\Http\Controllers\Store\CollectionController::class, 'show'])
    ->defaults('key', 'best-sellers')->name('collection.best');
Route::get('/super-sale', [\App\Http\Controllers\Store\CollectionController::class, 'show'])
    ->defaults('key', 'super-sale')->name('collection.sale');
// /christmas-sale/: /super-sale/'s products under a Christmas title and banner (App\Support\ChristmasSale).
Route::get('/christmas-sale', [\App\Http\Controllers\Store\CollectionController::class, 'show'])
    ->defaults('key', 'super-sale')->defaults('variant', 'christmas')->name('collection.christmas');
Route::get('/everything-under-54-aed', [\App\Http\Controllers\Store\CollectionController::class, 'show'])
    ->defaults('key', 'under-54')->name('collection.budget');

// Concern-led listings -- /concern/{concern}/. One route for all eight, so a
// ninth concern is a slug in ConcernCollections::ENABLED rather than another
// signed package. The file's own header explains why.
require __DIR__ . '/concern-collections.php';

// Wishlist. Held in a cookie, so it works for guests.
Route::get('/my-wishlist', [\App\Http\Controllers\Store\WishlistController::class, 'index'])->name('wishlist');
Route::get('/wishlist', fn () => redirect(\App\Support\Url::to('/my-wishlist/')));
Route::post('/wishlist/toggle', [\App\Http\Controllers\Store\WishlistController::class, 'toggle'])->name('wishlist.toggle');
Route::get('/wishlist/ids', [\App\Http\Controllers\Store\WishlistController::class, 'ids']);

Route::get('/reviews/captcha', [\App\Http\Controllers\Store\ReviewController::class, 'captcha']);
Route::post('/reviews/submit', [\App\Http\Controllers\Store\ReviewController::class, 'submit']);
Route::post('/reviews/{review}/helpful', [\App\Http\Controllers\Store\ReviewController::class, 'helpful']);

// #KBeautyBliss Spotted: /kbeautybliss-spotted/ (Lane HB, 2.60.372).
require __DIR__.'/spotted.php';

// Editable content pages. Kept last among the storefront routes so a real
// page never shadows a functional one.
Route::get('/privacy-policy', [\App\Http\Controllers\Store\PageController::class, 'show'])->defaults('slug', 'privacy-policy');
Route::get('/terms-and-conditions', [\App\Http\Controllers\Store\PageController::class, 'show'])->defaults('slug', 'terms-and-conditions');
Route::get('/delivery', [\App\Http\Controllers\Store\PageController::class, 'show'])->defaults('slug', 'delivery');
Route::get('/refund_returns', [\App\Http\Controllers\Store\PageController::class, 'show'])->defaults('slug', 'refund_returns');
Route::get('/faqs', [\App\Http\Controllers\Store\PageController::class, 'show'])->defaults('slug', 'faqs');
Route::get('/about', [\App\Http\Controllers\Store\PageController::class, 'show'])->defaults('slug', 'about');
Route::get('/contact-us', [\App\Http\Controllers\Store\PageController::class, 'show'])->defaults('slug', 'contact-us');

// Search — the layout has been advertising this endpoint with nothing serving it.
Route::get('/api/search', [\App\Http\Controllers\Store\SearchController::class, 'suggest'])->name('search.suggest');
Route::get('/api/search/starter', [\App\Http\Controllers\Store\SearchController::class, 'starter']);
Route::get('/api/human-check', [\App\Http\Controllers\Store\AccountPanelController::class, 'question']);

Route::get('/shop', [\App\Http\Controllers\Store\ShopController::class, 'index'])->name('shop');

// Category archives render through the same controller — same filters, same
// grid, same sort. URL Contract U-03: /product-category/{nested/path}/
/*
 * Repointed from an inline closure at a real controller, because the closure
 * could not 404 and that was doing measurable harm.
 *
 * It took basename() of the path and handed the last segment to ShopController,
 * which falls back to the whole catalogue for a slug it does not recognise. So
 * /product-category/zz-nope/ answered 200 with every product on the site, and
 * so did /product-category/made-up/zz-child/ — verified against a running
 * server before this change. That is an unbounded crawlable space of soft 404s
 * all serving the same duplicate content, and it also meant a renamed category
 * did not break its old URL so much as leave it answering 200 with the wrong
 * page, forever and invisibly.
 */
Route::get('/product-category/{path}', [\App\Http\Controllers\Store\CategoryArchiveController::class, 'show'])
    ->where('path', '.*')->name('category');
// Product — /product/{slug}/ per the URL Contract. The old ?slug= form redirects
// so any existing link keeps working rather than 404ing.
Route::get('/product/{slug}', [\App\Http\Controllers\Store\ProductController::class, 'show'])->name('product.show');
Route::get('/product', function (\Illuminate\Http\Request $request) {
    $slug = (string) $request->query('slug', '');

    return $slug === ''
        ? redirect(\App\Support\Url::redirect('/shop/'))
        : redirect(\App\Support\Url::redirect('/product/' . $slug . '/'), 301);
})->name('product');
// Cart — server-rendered page plus the endpoints the drawer uses. These sit in
// web.php, not api.php: the cart is identified by a cookie and protected by
// CSRF, and Laravel 11's api.php has neither session nor cookie middleware.
Route::get('/cart', [\App\Http\Controllers\Store\CartController::class, 'page'])->name('cart');

Route::prefix('api/cart')->group(function () {
    // Read-only diagnostic: cookie, cart id, line count. ADMIN ONLY, and it
    // has to be. Its own doc comment used to say "nothing sensitive" while the
    // handler returned the five most recently active carts SITE-WIDE — their
    // ids, customer_ids and token prefixes — to anyone who opened the URL.
    // That is a cross-customer leak and an account-enumeration oracle, and it
    // was live. The guard goes here rather than in the handler so that it
    // cannot be lost again by an edit to the controller.
    Route::get('/debug', [\App\Http\Controllers\Store\CartController::class, 'debug'])
        ->middleware('auth:admin');
    Route::get('/drawer',  [\App\Http\Controllers\Store\CartController::class, 'drawer']);
    require __DIR__.'/cart-token.php';   // a fresh CSRF token after a long absence (cart panel freeze fix)
    require __DIR__.'/cart-gifts-live.php';
    Route::post('/add',    [\App\Http\Controllers\Store\CartController::class, 'add']);
    Route::post('/update', [\App\Http\Controllers\Store\CartController::class, 'update']);
    Route::post('/remove', [\App\Http\Controllers\Store\CartController::class, 'remove']);
    // Throttled: CouponService::validate() answers differently for a code that
    // does not exist, one not active YET, one expired, and one fully redeemed.
    // That is deliberate UX, but unthrottled it lets anyone brute-force the
    // coupon namespace at line speed — including discovering promotions that
    // have not launched. 20/minute is far above any real shopper and far below
    // a useful enumeration rate. Found by Lane Z.
    // ▲ ITS OWN COUNTER (2.60.514). An unnamed throttle keys on the address
    // alone, so every unnamed throttle on the site shares ONE counter per IP:
    // the pings every page sends (/online, /api/viewed, the cart trail) used
    // up the coupon's 20 and a shopper's first tap answered "Too many tries"
    // (live, on the checkout, with the coupon applied). The prefix gives the
    // coupon a counter of its own; 20 a minute still stops enumeration.
    Route::post('/coupon', [\App\Http\Controllers\Store\CartController::class, 'coupon'])
        ->middleware('throttle:20,1,cart-coupon');
});

// Checkout — ported page, server-side totals, order placement.
Route::get('/checkout',         [\App\Http\Controllers\Store\CheckoutController::class, 'page'])->name('checkout');
Route::post('/api/checkout/rates', [\App\Http\Controllers\Store\CheckoutController::class, 'rates'])->name('checkout.rates');
Route::post('/checkout/place',  [\App\Http\Controllers\Store\CheckoutController::class, 'place'])->name('checkout.place');
Route::get('/checkout/success', [\App\Http\Controllers\Store\CheckoutController::class, 'success'])->name('checkout.success');
require __DIR__.'/checkout-return.php';
require __DIR__.'/order-pay.php';   // "Complete your order" from the reminder and payment-failed emails (Lane RL)
require __DIR__.'/gift-offers.php';   // Marketing -> Gift offers: an email's claim link, its moving clock, the exit popup (Lane GO)
require __DIR__.'/order-phone.php';   // "Update my number" from the UAE number email (2.60.562)
require __DIR__.'/order-address-link.php';   // "Update my address" from the address request email (4 Dec 2026)
Route::get('/skin-quiz',   [PageController::class, 'skinQuiz'])->name('skin-quiz');
Route::get('/reviews',     [PageController::class, 'reviewWall'])->name('review-wall');

// Phase 10 — Build my routine. Two storefront pages, at the storefront level
// and in no group: they publish nothing a shop page does not already publish,
// because the cards are the shop's own component. Both 404 unless the module is
// on, and it ships off. Mounted BEFORE the root catch-all at the end of this
// file, and 'routines' is in Store\PageController::RESERVED_SLUGS so an editor
// cannot publish a post at an address this route owns.
require __DIR__.'/build-my-routine.php';

// The journal. Four places publish /skincare-guide/ -- the homepage twice plus
// every post card, MenuDemo's Blog node, MegaMenuApiController, the admin Pages
// registry and the health check -- and nothing routed it, so all of those were
// 404s. Meanwhile canonical tags and IndexNow were submitting /post/{slug},
// which the site never linked. Published URL and canonical URL now agree.
Route::get('/skincare-guide/', [PageController::class, 'blog'])->name('blog');
// The article URL moved to the site root in 2.60.109, matching the live
// WordPress addresses the owner supplied. The legacy route and the `post` name
// now live in routes/kbb-brands-blog.php, required at the end of this file.

// The Laravel-era addresses, kept as 301s so existing links and anything
// already indexed survive. Lane GA: the Location they emit has to be the
// canonical form (trailing slash, current language), which is what
// Url::redirect() returns and what route() cannot.
require __DIR__ . '/kbb-journal-legacy.php';
Route::get('/app',         [PageController::class, 'app'])->name('app');

// ---------------------------------------------------------------------------
// Store back-office (admin). Session-guarded; API lives under /admin-api in the
// same web-session context (not api.php), so the admin guard is applied.
// ---------------------------------------------------------------------------
use App\Http\Controllers\Admin\PageController as AdminPage;
use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\AdminController;

require __DIR__.'/owner-app.php';   // the owner app at its secret address (Lane MAC)

Route::get('/' . $adminPath . '/login',  [AdminAuthController::class, 'showLogin'])->name('admin.login');
Route::post('/' . $adminPath . '/login', [AdminAuthController::class, 'login'])->name('admin.login.post');
Route::post('/' . $adminPath . '/logout',[AdminAuthController::class, 'logout'])->name('admin.logout');

// `use ($adminPath)` is required: a PHP closure does not inherit the enclosing
// scope, so without it $adminPath is undefined inside this group.
Route::middleware('auth:admin')->group(function () use ($adminPath) {
    Route::get('/' . $adminPath, [AdminPage::class, 'app'])->name('admin');

    /*
    | Reads the tail of the real error log — for diagnosing a page that's
    | throwing a 500 with nothing useful shown to the visitor. Requires being
    | logged into the admin panel, same as everything else in this group; no
    | separate token to configure or lose track of, since whoever can reach
    | this URL is already someone who can already see everything else here.
    */
    Route::get('/' . $adminPath . '/kbb-health-log', function (\Illuminate\Http\Request $request) {
        $path = storage_path('logs/laravel.log');

        if (! is_file($path)) {
            return response()->json(['ok' => true, 'log' => '(no log file yet)']);
        }

        $lines = (int) $request->query('lines', 200);
        $lines = max(20, min($lines, 2000));

        // Tail without reading the whole file — this log can grow large over
        // a long-running site, and a health check should never be the thing
        // that exhausts memory on the server it is trying to diagnose.
        $handle = fopen($path, 'r');
        $buffer = '';
        $chunk = 4096;
        fseek($handle, 0, SEEK_END);
        $pos = ftell($handle);
        $found = 0;

        while ($pos > 0 && $found <= $lines) {
            $read = min($chunk, $pos);
            $pos -= $read;
            fseek($handle, $pos);
            $data = fread($handle, $read);
            $buffer = $data . $buffer;
            $found = substr_count($buffer, "\n");
        }

        fclose($handle);

        $tail = implode("\n", array_slice(explode("\n", $buffer), -$lines));

        return response('<pre style="white-space:pre-wrap;font-size:12px;padding:20px">'
            . htmlspecialchars($tail) . '</pre>');
    })->name('kbb.health.log');

    /*
    | A direct, definitive answer to "is this route actually registered" —
    | no SSH or file access needed. Lists every route Laravel currently has
    | matching a given search term, straight from the live route table
    | Laravel is actually dispatching against, not from reading the source
    | file (which can differ from what's really loaded if a stale compiled
    | cache or anything else is in play).
    */
    Route::get('/' . $adminPath . '/kbb-route-check', function (\Illuminate\Http\Request $request) {
        $search = (string) $request->query('search', 'demo-content');
        $rows = [];

        foreach (\Illuminate\Support\Facades\Route::getRoutes() as $route) {
            if (str_contains($route->uri(), $search)) {
                $rows[] = implode('|', $route->methods()) . '  ' . $route->uri()
                    . '  →  ' . ($route->getActionName() ?: '(closure)');
            }
        }

        $body = $rows ? implode("\n", $rows) : "No routes found matching \"{$search}\".";

        return response('<pre style="white-space:pre-wrap;font-size:13px;padding:20px">'
            . htmlspecialchars($body) . '</pre>');
    })->name('kbb.route.check');

    Route::prefix('admin-api')->middleware(\App\Http\Middleware\NoStoreAdminApi::class)->group(function () {
        // Catalog → Reorder — the global product sort/menu_order value,
        // edited one category's slice at a time. See the controller's own
        // doc comment for why this is a single global column, not one
        // value per category.
        Route::post('/media/upload', [\App\Http\Controllers\Admin\MediaUploadController::class, 'upload']);
        Route::get('/redirects', [\App\Http\Controllers\Admin\RedirectsApiController::class, 'index']);
        Route::get('/schema-inspect', [\App\Http\Controllers\Admin\SchemaInspectorApiController::class, 'inspect']);
        Route::get('/catalogue-audit', [\App\Http\Controllers\Admin\CatalogueAuditApiController::class, 'scan']);
        Route::post('/redirects', [\App\Http\Controllers\Admin\RedirectsApiController::class, 'store']);
        Route::post('/redirects/{redirect}/toggle', [\App\Http\Controllers\Admin\RedirectsApiController::class, 'toggle']);
        Route::delete('/redirects/{redirect}', [\App\Http\Controllers\Admin\RedirectsApiController::class, 'destroy']);
        Route::post('/redirects/not-found/{notFound}/resolve', [\App\Http\Controllers\Admin\RedirectsApiController::class, 'resolveNotFound']);
        Route::delete('/redirects/not-found/{notFound}', [\App\Http\Controllers\Admin\RedirectsApiController::class, 'destroyNotFound']);
        Route::get('/catalog/products', [\App\Http\Controllers\Admin\CatalogProductsApiController::class, 'index']);
        Route::get('/demo-content', [\App\Http\Controllers\Admin\DemoContentController::class, 'status']);
        Route::get('/posts', [\App\Http\Controllers\Admin\PostsApiController::class, 'index']);

        /*
         * Writing an article, as opposed to listing them. This group and
         * nothing else: two of these routes publish a page at the SITE ROOT of
         * this shop's own domain in one request, and /api/* is unauthenticated
         * by design. Content -> Blog Posts was a read-only table by its own
         * subtitle, over a "real page" for editing that did not exist, and
         * POST /admin-api/posts answered 405 -- so an owner who had WRITTEN an
         * article, rather than exported one from WordPress, had nowhere to put
         * it. Which is awkward, given both SEO research rounds concluded the
         * ranking now moves on writing rather than on code.
         */
        require __DIR__.'/post-editor-admin.php';
        Route::post('/demo-content/{type}/import', [\App\Http\Controllers\Admin\DemoContentController::class, 'import']);
        Route::post('/demo-content/{type}/remove', [\App\Http\Controllers\Admin\DemoContentController::class, 'remove']);
        Route::post('/demo-content/import-all', [\App\Http\Controllers\Admin\DemoContentController::class, 'importAll']);
        Route::post('/demo-content/remove-all', [\App\Http\Controllers\Admin\DemoContentController::class, 'removeAll']);
        Route::post('/catalog/products/{product}/toggle-featured', [\App\Http\Controllers\Admin\CatalogProductsApiController::class, 'toggleFeatured']);
        Route::get('/catalog/reorder/scopes', [\App\Http\Controllers\Admin\CatalogReorderApiController::class, 'scopes']);
        Route::get('/catalog/reorder/{type}/{id}/products', [\App\Http\Controllers\Admin\CatalogReorderApiController::class, 'products'])->where('type', 'category|brand')->where('id', '[0-9]+');
        Route::post('/catalog/reorder/{type}/{id}/save-page', [\App\Http\Controllers\Admin\CatalogReorderApiController::class, 'savePage'])->where('type', 'category|brand')->where('id', '[0-9]+');
        Route::post('/catalog/reorder/{type}/{id}/move', [\App\Http\Controllers\Admin\CatalogReorderApiController::class, 'moveAbsolute'])->where('type', 'category|brand')->where('id', '[0-9]+');
        // (Lane RL) One Save: the page's order and every queued move, one request, one transaction.
        Route::post('/catalog/reorder/{type}/{id}/apply', [\App\Http\Controllers\Admin\CatalogReorderApiController::class, 'apply'])->where('type', 'category|brand')->where('id', '[0-9]+');
        Route::post('/catalog/reorder/{type}/{id}/auto-sort', [\App\Http\Controllers\Admin\CatalogReorderApiController::class, 'autoSort'])->where('type', 'category|brand')->where('id', '[0-9]+');

        // Pages, split by who owns them: the storefront's fixed routes versus
        // rows in the pages table.
        // Login / register panel.
        Route::get('/account-panel',  [\App\Http\Controllers\Admin\AccountPanelApiController::class, 'show']);
        Route::post('/account-panel', [\App\Http\Controllers\Admin\AccountPanelApiController::class, 'save']);

        // Product styles: how cards look everywhere they appear.
        // Growth & Marketing → Newsletter.
        // Store → Delivery & Shipping → Extended.
        Route::get('/extended-delivery',         [\App\Http\Controllers\Admin\ExtendedDeliveryApiController::class, 'show']);
        Route::post('/extended-delivery',        [\App\Http\Controllers\Admin\ExtendedDeliveryApiController::class, 'save']);

        // Store → Delivery & Shipping.
        Route::get('/shipping',  [\App\Http\Controllers\Admin\ShippingApiController::class, 'show']);
        Route::post('/shipping', [\App\Http\Controllers\Admin\ShippingApiController::class, 'save']);

        // Store → Payment & Shipping Rules.
        Route::get('/pay-ship-rules',  [\App\Http\Controllers\Admin\PayShipRulesApiController::class, 'show']);
        Route::post('/pay-ship-rules', [\App\Http\Controllers\Admin\PayShipRulesApiController::class, 'save']);

        // Gateway credentials. Inside this group because it reads and writes
        // encrypted Stripe/Tabby/Tamara secrets; outside it, they would be
        // world-readable.
        require __DIR__.'/payments-admin.php';

        // Store -> Quiqup settings, Orders -> Schedule with Quiqup / labels / cancel / re-book (Lane QQB).
        // Inside admin-api for the same reason as payments: it reads encrypted keys.
        require __DIR__.'/quiqup-admin.php';

        // Capture and refund settlement. Same group, same reason, only more
        // so: these endpoints move money. Capture takes a customer's funds;
        // the settlement read exposes what an authorisation is still worth.
        require __DIR__.'/payments-settlement.php';
        // Store → Uncaptured orders: READ list of Tabby authorised-but-never-
        // captured orders, beside the capture endpoint above.
        require __DIR__.'/tabby-captures-admin.php';

        /*
         * Tabby's own two endpoints. Same group, same reason as the two files
         * above: one registers this shop's webhook with Tabby per country, and
         * the other releases an authorisation that was never captured — both
         * move or unmove money, and both carry their own capability
         * (`payments.manage` and `orders.money`) rather than riding on a
         * wildcard. Lane PG2.
         */
        require __DIR__.'/payments-tabby.php';

        /*
         * Tamara's five provider-side endpoints (Lane PG1). Same group, same
         * reason: they register and remove this shop's webhook with Tamara,
         * refresh which baskets are offered BNPL at all, and sweep for
         * approvals whose notification never arrived — marking the approved
         * ones PAID. The sweep names no order and accepts no amount, so it
         * cannot be pointed at one, but it writes to orders.
         */
        require __DIR__.'/payments-tamara.php';

        /*
         * Releasing an authorisation nobody captured — ONE file, for every
         * gateway that can do it.
         *
         * PG1 and PG2 both wrote these two routes, in their own gateway's file,
         * and both mounted would have registered POST orders/{id}/void TWICE:
         * Laravel takes the last require, so the order of these lines would
         * have silently decided which controller method served every release in
         * the shop, and the loser's tests would have gone on passing against a
         * method nothing called. The endpoint names no provider anywhere —
         * PaymentVoider asks the registry — so it belongs to neither of them.
         */
        require __DIR__.'/payments-void.php';

        /*
         * The payments preflight check. Same group as the two files above, and that
         * placement is the whole point: it reports which credential fields are still
         * empty and echoes the exact request a gateway would send, redacted. Outside
         * auth:admin that is a map of this shop's payment configuration handed to
         * anybody who asks.
         */
        require __DIR__.'/payments-preflight.php';

    /*
     * Reconciliation. Same group, and for a stronger reason than the file
     * above: it moves no money, but what it RETURNS is a list of this shop's
     * payments, order numbers, provider references and amounts, together with a
     * precise description of where its money handling is weak. That is worse to
     * publish than the preflight beside it.
     */
    require __DIR__.'/payments-reconcile.php';

    /*
     * Stripe connect / disconnect. Same group: one of these takes a live secret
     * key in a request body and another takes the shop off its card processor
     * and deletes a webhook endpoint inside the owner's own Stripe account.
     */
    require __DIR__.'/payments-connect.php';

    /*
     * The Connect PLATFORM application — what the one-click button needs before
     * it can exist. Same group: it returns what this shop has stored for a
     * platform registration, and a read that describes a shop's payment
     * configuration is not a read to serve to the internet.
     */
    require __DIR__.'/payments-connect-platform.php';

    /*
     * The admin side of the back-in-stock and basket-reminder features: who is
     * waiting for what, the demand report, and the send. Inside this group
     * because the demand list is every address that has asked this shop for a
     * product — a marketing list of real customers, and the sort of thing
     * routes/api.php has leaked three times.
     */
    require __DIR__.'/outbound-admin.php';

    /*
     * The Translation console's API. Same group, and two of these earn it on
     * their own: /translations/machine/run spends the owner's money against his
     * own Google Cloud account, billed per character, and
     * /translations/settings writes the key it spends it with. The third reason
     * is quieter and worse — POST /translations writes text the storefront
     * renders to every shopper, so unauthenticated it is a way to put arbitrary
     * words on this shop's product pages.
     */
    require __DIR__.'/ar-preview-admin.php';   // Translation -> Settings -> Private Arabic preview link (Lane AR); before translations-admin.php so its static segments come first
    require __DIR__.'/translations-admin.php';

        // The storefront health check behind Dashboard → Check now and Safety →
        // Debug & Monitor. Inside this group and nowhere else: when a page is
        // broken it answers with the exception message and the application file
        // and line that threw, which is the same class of thing as the raw error
        // log. Its capability is system.diagnostics, which is owner-only for
        // that reason — a support account that cannot read the log must not be
        // handed the interesting lines out of it.
        //
        // The require goes INSIDE this group rather than beside it because
        // RouteRegistrar::middleware() REPLACES rather than appends: a chained
        // ->middleware() on a fresh registration silently drops NoStoreAdminApi,
        // and the lane that wrote this hit exactly that and had an anonymous
        // caller run the check.
        require __DIR__.'/health-admin.php';

        /*
         * Platform → Cache. Same group, and it has to be: three of its four
         * routes WRITE -- they save the policy and drop the compiled route,
         * config and view caches of a running shop -- so they need `web`,
         * `auth:admin` and NoStoreAdminApi exactly as the siblings around them
         * do. Its own capability is `cache.manage`, owner-only, rather than a
         * reuse of store.settings: the day store.settings is reasonably widened
         * to a manager, the ability to drop a live shop's route table must not
         * widen with it from a different file.
         *
         * Registering the MIDDLEWARE is a separate matter and is not done here.
         * CacheHeaders is appended to the `web` group from
         * AppServiceProvider::boot(), because bootstrap/ is on
         * BuildPackage::NEVER_SHIP and no package could ever edit it -- the
         * same reason SetLocaleFromPath is registered there. Its predecessor
         * was documented as a hand-edit to bootstrap/app.php, never applied,
         * and sat inert for months.
         */
        require __DIR__.'/cache-admin.php';

        /*
         * Appearance → Cart page: the 69 settings behind the squeezed layout,
         * and the product picker that fills the Recommended rail. Same group as
         * its siblings -- it writes settings and reads the catalogue, so it
         * needs web, auth:admin and NoStoreAdminApi.
         *
         * Its capability is `cartpage.manage`, not a reuse of content.manage:
         * narrowing one must not silently narrow the other from a different
         * file. The picker returns an allowlisted shape, never the model --
         * `products` carries wc_id, sku and total_sales.
         */
        require __DIR__.'/cart-page-admin.php';

        /*
         * Appearance → Checkout page: the spacing behind the two-column
         * desktop checkout and the stacked mobile one, stored separately.
         * Same group as its siblings -- it writes settings, so it needs web,
         * auth:admin and NoStoreAdminApi.
         *
         * Its capability is `checkoutpage.manage`, not a reuse of
         * cartpage.manage: two storefront screens that can be delegated apart.
         * Nothing here reads a model, so there is no allowlist to get wrong --
         * every value that crosses is an integer or a boolean from a schema
         * both sides know.
         */
        require __DIR__.'/checkout-page-admin.php';

        /*
         * Appearance → Footer: the slim bar at the foot of the cart page and
         * the checkout. Same group as its siblings -- it writes settings, so
         * it needs web, auth:admin and NoStoreAdminApi.
         *
         * Its capability is `slimfooter.manage`. Nothing here reads a model;
         * every value that crosses is a string, an integer or a boolean from a
         * schema both sides know.
         */
        require __DIR__.'/slim-footer-admin.php';

        /*
         * Appearance → Site layout. Lane W1: the one number the whole shop is
         * wide (1680px) and the one rule that derives the product grid's column
         * count, replacing six disagreeing page containers and ten media
         * queries. Same group, same reason as the rows above it -- it writes
         * settings rows and needs its own capability, `sitelayout.manage`.
         */
        require __DIR__.'/site-layout-admin.php';
        require __DIR__.'/page-wash-admin.php';
        require __DIR__.'/whatsapp-button-admin.php';
        require __DIR__.'/site-app-admin.php';   // App -> Site App (Lane PW)
        // Appearance → Coming Soon page (Lane CS): `comingsoon.manage`, owner only.
        require __DIR__.'/coming-soon-admin.php';
        require __DIR__.'/time-deal-admin.php';

        /*
         * Store → Security. Lane C. Inside this group for the reason the
         * health-admin comment above gives: RouteRegistrar::middleware()
         * REPLACES rather than appends, so a fresh registration with a chained
         * ->middleware() silently drops NoStoreAdminApi -- and every row this
         * screen returns carries an operator's email and an IP address.
         * Capability `security.view`, owner only, deliberately not
         * `system.diagnostics` so that widening diagnostics later cannot widen
         * this from another file.
         */
        require __DIR__.'/security-admin.php';

        // Growth & Marketing → Cart Tracking (Lane CT). Same group and the
        // same reason as Security: every row carries a shopper's IP address.
        // carttracking.view / carttracking.block, owner and manager.
        require __DIR__.'/cart-tracking-admin.php';

        // Growth & Marketing → Push Notifications (Lane PN): campaigns to the shop
        // app's subscribed phones, the automations, analytics. push.view / push.send.
        require __DIR__.'/push-admin.php';

        // Growth & Marketing → Google Shopping feed (Lane SEO): the feed switch,
        // its address and contents. marketing.feed, owner and manager.
        require __DIR__.'/merchant-feed-admin.php';

        // Store → Payments → Cash on delivery → Refused deliveries (Lane CODR).
        // Customers' emails and phones: this guarded group only.
        // codrefusals.view / codrefusals.manage, owner.
        require __DIR__.'/cod-refusals-admin.php';
        require __DIR__.'/prices-updates-admin.php';   // Prices Updates (Lane PRICES)
        require __DIR__.'/ads-autopilot-admin.php';

        // Growth & Marketing → Free gifts (Lane FG): spend ranges, their gifts,
        // the gift-only flag, display and texts. freegifts.view / freegifts.manage.
        require __DIR__.'/free-gifts-admin.php';
        require __DIR__.'/free-gifts-quick-admin.php';
        require __DIR__.'/free-gift-templates-admin.php';

        // Growth & Marketing -> Gift offers (Lane GO): the extra full-size gift
        // in the abandoned-cart and pending-order emails and the exit popup.
        // giftoffers.view / giftoffers.manage, owner and manager.
        require __DIR__.'/gift-offers-admin.php';

        /*
         * Store → SEO & Meta → SEO Audit. Lane S. Same group, same reason.
         * Its rows are four hand-built keys and never a model: the tables it
         * walks carry `wc_id`, `sku` and `total_sales`, which is the exact
         * shape ApiSecurityTest exists for.
         */
        require __DIR__.'/seo-audit-admin.php';

        /*
         * Store → SEO & Meta → Overview, and the live Google preview that now
         * sits above the SEO boxes on four editors. Lane S7. Same group, same
         * reason: POST /admin-api/seo-preview renders through the real
         * Support\Seo rather than reproducing its rules in JavaScript -- which
         * would have been a FIFTH dialect of rules this project has already paid
         * for four times, and which the lane's own test caught it getting wrong.
         */
        require __DIR__.'/seo-back-office.php';
        require __DIR__.'/seo-keywords-admin.php';

        // Store -> SEO Desk: approve or reject what the research agent proposes (capability seo.desk).
        require __DIR__.'/seo-desk-admin.php';

        // Brand CRUD and the directory display mode. Same group: it writes
        // catalogue records and accepts an uploaded logo path.
        require __DIR__.'/brands-admin.php';

        // The Customers screen: list, detail, export. Inside this group because
        // every row is personal data — name, email, phone, address and what the
        // person has spent. Outside it, the whole customer table is public.
        require __DIR__.'/customers-admin.php';

        // The Orders screen: list, export, bulk actions. Its paths are FLAT
        // (orders-list, not orders/list) because line 432 above registers
        // /orders/{id} with no constraint on {id} — a nested /orders/list is
        // matched by it, and whichever registered first wins. Flat names
        // cannot collide however these requires are ordered.
        require __DIR__.'/orders-admin.php';
        require __DIR__.'/order-detail-admin.php';
        // Store -> Orders -> (an order): change the payment method, apply / remove a coupon (2.60.641).
        require __DIR__.'/order-payment-edit.php';
        require __DIR__.'/order-pay-link-admin.php';   // Store -> Orders -> (order) -> Send order link (Lane OL)
        require __DIR__.'/order-phone-request-admin.php';   // Store -> Orders -> (order) -> Billing -> Phone -> Ask for UAE number (2.60.562)
        require __DIR__.'/order-address-request-admin.php';   // Store -> Orders -> (order) -> Shipping -> Ask to confirm address (4 Dec 2026)

        // Store → New Order: creating an order on a customer's behalf for the
        // WhatsApp and Instagram orders that never touch the website. Paths are
        // /manual-orders/... rather than hanging off /orders because
        // /orders/{id} above carries no constraint and would swallow /orders/new.
        require __DIR__.'/manual-orders-admin.php';

        // Store → Coupons. Inside this group and nowhere else: these endpoints
        // return the redemption list, which carries customer email addresses,
        // so mounting them unguarded would publish a customer list keyed by
        // which promotion each person answered.
        require __DIR__.'/coupons-admin.php';

        // The Import / Export screen. Same group and the same reason: it
        // accepts uploaded CSVs and writes customers, orders and products —
        // outside auth:admin that is a stranger rewriting the catalogue.
        require __DIR__.'/import-admin.php';

        // Store → Import → a large export uploaded in pieces (Lane IE2). Same
        // group and the same reason as the import file above: these endpoints
        // write, join and delete files on the server's disk. Inside the group
        // that carries `auth:admin` and NoStoreAdminApi, never under /api/.
        require __DIR__.'/import-parts-admin.php';

        /*
         * Lane A's "Articles at addresses the shop owns" report, mounted here
         * and not beside it: the `/import/` prefix is what makes
         * AdminCapabilities' existing `['*','admin-api/import/**','data.import']`
         * rule cover it. A prefix of its own would have fallen through to the
         * closed owner-only default, and the person who needs this list is the
         * person doing the migration.
         *
         * It writes nothing -- no transaction, no checkpoint, no ledger row --
         * so it is safe to open while an import is in flight.
         */
        require __DIR__.'/import-articles-admin.php';

        /*
         * The same report as a SCREEN (Lane U3). The two routes above answer in
         * JSON and in CSV, which meant the owner had to know an admin-api URL
         * and read a JSON body to see a list he has to act on by hand, one
         * article at a time, before the old site is switched off.
         *
         * Mounted in this group for exactly the reason the block above gives:
         * the `/import/` prefix is what the existing `data.import` rule covers.
         * Nothing is chained onto it -- RouteRegistrar::middleware() REPLACES
         * rather than appends, so a ->middleware() here would drop
         * NoStoreAdminApi off a page that names the owner's own article titles.
         */
        require __DIR__.'/import-articles-page.php';

        // Store → Import → "What has been imported" (Lane GF). The read side of
        // the same screen: the record of which export this shop's data came
        // from, when it was taken and what each run did. Same group, because it
        // names the owner's own site, the digests of his export files and the
        // note text lifted out of his catalogue.
        //
        // ▲ THIS REQUIRE WAS MISSING AND THE COMMENT ABOVE WAS NOT. Lane GF
        //   shipped routes/import-history-admin.php with a header that says
        //   "LIVE. routes/web.php requires this file", the note above was
        //   written into this file, and the one line between them never was:
        //   `git log -S"import-history-admin" -- routes/web.php` finds no
        //   commit that ever added or removed it. So GET /admin-api/import/
        //   history, /history-page and /history.csv have answered 404 since the
        //   screen was written -- and admin/app.blade.php:8438 renders a link
        //   to /import/history-page that the owner can click TODAY and land on
        //   a 404. The controller exists; nothing was ever wrong but this line.
        //
        //   A comment describing a require is not a require. That is the
        //   failure shape, and it is the second one this round: the card form's
        //   two reports had the same defect from the other side, a perfect
        //   header and no line. Found by Lane FIN2 sweeping for exactly this.
        require __DIR__.'/import-history-admin.php';

        // Store → Import → the run that keeps going with the tab closed (Lane
        // GO). Same group and the same reason as the two files above: pressing
        // this makes the shop rewrite its own catalogue, customer list and
        // order history, unattended, for as long as it takes.
        require __DIR__.'/import-background-admin.php';

        // Store → Import → "Clean up before the migration" (Lane IE). Same
        // group and emphatically the same reason: these endpoints DELETE rows.
        // They sit inside the group that already carries `auth:admin` and
        // NoStoreAdminApi, behind the owner-only `data.cleanup` capability, and
        // deliberately NOT under /api/ — which is unauthenticated in this shop,
        // and where a delete endpoint would be a public one.
        require __DIR__.'/cleanup-admin.php';

        // Store → Import → "Addresses & pictures" (Lane GB). Same group and the
        // same reason: one of these endpoints writes the redirect rows that
        // move every visitor who lands on an address this shop does not serve,
        // and another rewrites every image path in the catalogue.
        require __DIR__.'/urls-media-admin.php';
        require __DIR__.'/media-sideload-admin.php';

        // Invoices and packing slips. Same group: an invoice carries the
        // customer's name, address and phone, and the URL deliberately holds
        // no token of its own — the admin session is the only thing standing
        // between an order id and somebody's delivery address.
        require __DIR__.'/invoices-admin.php';

        // A sample order the owner can make and throw away, so the four
        // documents above can be looked at on a shop that has no orders yet --
        // which is where this one has been all round. Its own capability,
        // owner only, because it is the only back-office endpoint that writes
        // a row into `orders`.
        require __DIR__.'/sample-order-admin.php';

        // The same four documents for several orders at once (Lane GC). Same
        // group and the same reason as the file above, only more so: one
        // response can carry a hundred buyers' names, street addresses, phone
        // numbers and order values.
        require __DIR__.'/bulk-documents-admin.php';

        // Mail settings and the test-send. Inside this group deliberately: an
        // unauthenticated endpoint that sends mail to a caller-supplied address
        // is an open relay.
        require __DIR__.'/mail-admin.php';

        // Emails → Overview / Sending & delivery / Design & branding (Lane RK, E1).
        require __DIR__.'/emails-admin.php';
        require __DIR__.'/emails-templates-admin.php';   // Emails → Customer emails + the template editor (Lane EK)
        require __DIR__.'/review-request-admin.php';   // Emails → Customer emails → Review request → Schedule & rules (Lane RV)
        require __DIR__.'/marketing-emails-admin.php';   // Growth & Marketing → Marketing Emails (Lane MK)
        require __DIR__.'/marketing-report-admin.php';   // Marketing Emails → Reports: recipients, CSV, open tracking (Lane ER)
        require __DIR__.'/email-health-admin.php';   // Growth & Marketing → Bounces & unsubscribes (Lane EB)

        // Categories and attributes. Same guarded group: these write catalogue
        // records and accept an uploaded image.
        require __DIR__.'/catalog-admin.php';

        /*
         * The five product-page designs the owner is choosing between (Lane
         * PDP). PREVIEW ONLY -- nothing here is reachable from the shop, and a
         * test fetches the real product page with ?layout=, ?pv=, ?candidate=
         * and ?lang= and requires byte-identity with the plain page, because a
         * previous round put a ?layout= switch on the live template and it cost
         * ~240 lines of dead CSS to take out again.
         *
         * Inside this group, and governed by the catalog.view rule that already
         * covers admin-api/catalog/** -- so it needs no capability of its own.
         */
        require __DIR__.'/pdp-preview-admin.php';

        /*
         * Catalog → Sets. A set is a `products` row with type='set' plus the
         * product_set_items pivot, so these endpoints create, reprice,
         * republish and DELETE products — and GET /admin-api/sets/products
         * lists the whole catalogue by name and SKU. Inside this guarded group
         * for both of those reasons, beside the rest of Catalog.
         */
        require __DIR__.'/sets-admin.php';

        /*
         * Catalog -> Sets: the stock rule. Reads and writes how a set's
         * availability follows its members' — same group as the rest of
         * Catalog, for the same reason.
         */
        require __DIR__.'/sp-set-stock-admin.php';

        /*
         * Catalog -> Product tabs. Writes global tabs and the per-product
         * overrides that hide or replace them, and a tab's body is rich text
         * printed on every product page — so it sits inside this guarded group
         * with the rest of Catalog, behind its own producttabs.manage
         * capability.
         */
        require __DIR__.'/product-tabs-admin.php';

        /*
         * Appearance → Banners. Writes banner sets and cards, and accepts image
         * addresses, so it belongs inside this guarded group like every other
         * catalogue-adjacent writer. Its package ships
         * 2027_03_22_000200_clear_caches_cards_banner.
         */
        require __DIR__.'/banners-admin.php';

        /*
         * Appearance → Grid sections (Lane GS). The owner's ONE reusable
         * product-grid section, used as many times as he likes. Writes what the
         * front page shows, reads the catalogue for the manual picker, and
         * renders a storefront partial from an unsaved draft — so it belongs
         * inside this guarded group like every other Appearance writer. Its own
         * capabilities are `gridsections.view` and `gridsections.manage`; its
         * package ships 2027_05_11_000100_clear_caches_grid_sections.
         */
        require __DIR__.'/grid-sections-admin.php';

        // Appearance → Banners → Brand banners (one banner per product). Ships
        // 2028_03_16_100200_clear_caches_brand_banners.
        require __DIR__.'/brand-banners-admin.php';

        // Catalog → Categories & Brands: merge, the redirect ledger, and the
        // brand tree with its reorder. Same guarded group — the redirect
        // ledger is a map of the store's old URLs and the merge endpoint
        // moves every product out of a category.
        require __DIR__.'/categories-brands-admin.php';

        // The storefront's admin bar and quick-edit pencil (Lane RA). Owner-only
        // capabilities storefront.adminbar / storefront.quick_edit.
        require __DIR__.'/storefront-admin.php';

        // Content → Media Library: the grid of every image uploaded through the
        // admin, its search, and what each image is used by before deleting it.
        require __DIR__.'/media-library-admin.php';
        require __DIR__.'/rte-media-admin.php';

        /*
         * Content -> Shoppable video (Lane V2). Beside the Media Library
         * because that is where its poster comes from: the poster has no file
         * input of its own, by AdminMediaPickerEverywhereTest's rule, so a
         * picture reaches a video only through the library's own picker.
         *
         * Its own capabilities, ugc.view and ugc.manage, rather than reusing
         * content.manage -- an operator who may write an article is not
         * thereby someone who may publish a customer's face on the shop, and
         * the rights fields on this screen are why. AdminCapabilityMapTest
         * fails a route that falls through to the owner-only default.
         *
         * Nothing here reaches the storefront: no route, no section, no query
         * on any page that exists today, asserted by rendering five storefront
         * pages byte-for-byte identically with a published video in the table.
         */
        require __DIR__.'/ugc-admin.php';

        // (Lane IGR) Content → Instagram, the API module and its "Connect with
        // Facebook" handshake, was retired at the owner's request; its require
        // of instagram-admin.php is gone. Instagram is Content → Instagram embeds.
        require __DIR__.'/spotted-admin.php';   // Appearance → #KBeautyBliss Spotted (Lane HB)
        require __DIR__.'/ig-embeds-admin.php';   // Content → Instagram embeds (Lane IGE), `igembeds.manage`

        // Content → Media Library → "Make phone-sized copies": the tally, and
        // the bounded batch that walks the existing catalogue making the
        // smaller copies a phone actually downloads. Same group and the same
        // reason as the media library itself — it reads and writes files under
        // the web root. Its paths sit under admin-api/media, so the capability
        // map's existing content.manage entry covers them.
        require __DIR__.'/image-sizes-admin.php';

        // Content → Media Library → WebP images (Lane WP): settings and the
        // bulk converter. Same group as the media library; the capability map
        // gives admin-api/media/webp/** to media.optimize, above media/**.
        require __DIR__.'/webp-admin.php';

        // Catalog → Image SEO (Lane IR): rename product pictures to the product
        // name and bulk alt text; `media.image_seo`, owner and manager.
        require __DIR__.'/image-seo-admin.php';
        require __DIR__.'/concern-sync-admin.php';
        require __DIR__.'/new-arrivals-admin.php';   // Catalog -> New Arrivals (Lane NA)
        require __DIR__.'/best-sellers-admin.php';   // Catalog -> Best Sellers (2.60.661)
        require __DIR__.'/product-labels-admin.php';   // Catalog -> Labels (Lane LBL)
        require __DIR__.'/recent-localise-admin.php';   // Catalog -> Translate & categorise (Lane LT)
        require __DIR__.'/ar-structure-admin.php';      // Catalog -> Translate & categorise -> Arabic spacing (Lane ARDX)

        // Content → HTML Blocks: reusable snippets placed into pages and posts
        // with [kbb_block slug="…"].
        require __DIR__.'/html-blocks-admin.php';

        // Catalog → Products: the list, inline edits, the detail panel, guarded
        // bulk actions and the filtered CSV export. Flat paths on purpose —
        // /admin-api/products/{id} above carries no constraint on {id}, so a
        // nested /catalog/products/... would be decided by where this line sits.
        require __DIR__.'/catalog-products-admin.php';
        // Lane REV: Dashboard -> Revenue (this month / 30 days / year / a month / a year / two dates).
        require __DIR__.'/revenue-report-admin.php';


        // Catalog → Product editor: the full editor (gallery, categories, rich
        // description, SEO, scheduled publishing). Distinct prefix from the
        // create endpoints above, so mounting both is safe; the older create
        // path is the one to retire once this screen has been used in anger.
        require __DIR__.'/product-editor-admin.php';
        require __DIR__.'/variant-options-admin.php';
        require __DIR__.'/product-photo-admin.php';

        // Catalog → Build my routine: role tagging, the routines and the
        // module's settings. Same guarded group as the rest of admin-api —
        // GET /admin-api/routine-products lists every product INCLUDING drafts
        // and scheduled rows with their SKUs, which is an inventory of the shop
        // and never belongs in routes/api.php.
        require __DIR__.'/build-my-routine-admin.php';

        // The product editor's per-admin panel arrangement. Same guarded
        // group: it reads and writes a preference row keyed to the signed-in
        // admin, so it must never be reachable without one.
        require __DIR__.'/editor-layout-admin.php';

        // Growth & Marketing → Marketing Pixels.
        Route::get('/marketing-pixels',  [\App\Http\Controllers\Admin\MarketingPixelsApiController::class, 'show']);
        Route::post('/marketing-pixels', [\App\Http\Controllers\Admin\MarketingPixelsApiController::class, 'save']);
        // Connect wizards, checks, Last events, Connect with Facebook, Custom code (Lane MP).
        // marketing.pixels.connect (owner, manager); custom code marketing.customcode (owner).
        require __DIR__.'/marketing-pixels-connect-admin.php';

        // Catalogue → Product Labels.
        Route::get('/product-labels',  [\App\Http\Controllers\Admin\ProductLabelsApiController::class, 'show']);
        Route::post('/product-labels', [\App\Http\Controllers\Admin\ProductLabelsApiController::class, 'save']);

        // Store → Modules.
        Route::get('/modules',  [\App\Http\Controllers\Admin\ModulesApiController::class, 'show']);
        Route::post('/modules', [\App\Http\Controllers\Admin\ModulesApiController::class, 'save']);

        // Appearance → Mobile Header.
        Route::get('/mobile-header',  [\App\Http\Controllers\Admin\MobileHeaderApiController::class, 'show']);
        Route::post('/mobile-header', [\App\Http\Controllers\Admin\MobileHeaderApiController::class, 'save']);

        // Appearance → Section dividers.
        Route::get('/dividers',  [\App\Http\Controllers\Admin\SectionDividersApiController::class, 'show']);
        Route::post('/dividers', [\App\Http\Controllers\Admin\SectionDividersApiController::class, 'save']);

        // Store → Mega Menu → Add items (Lane MX): the list of categories, brands,
        // pages, posts and collections, and the one request that files picked
        // ones into a column. BEFORE the block below, whose unconstrained
        // POST /mega-menu/{item} would otherwise take /mega-menu/pick.
        require __DIR__.'/mega-menu-picker-admin.php';

        Route::get('/mega-menu/menus',           [\App\Http\Controllers\Admin\MegaMenuApiController::class, 'menus']);
        Route::post('/mega-menu/menus',          [\App\Http\Controllers\Admin\MegaMenuApiController::class, 'createMenu']);
        Route::post('/mega-menu/demo',           [\App\Http\Controllers\Admin\MegaMenuApiController::class, 'loadDemo']);
        Route::post('/mega-menu/menus/{menu}',   [\App\Http\Controllers\Admin\MegaMenuApiController::class, 'updateMenu']);
        Route::post('/mega-menu/menus/{menu}/delete', [\App\Http\Controllers\Admin\MegaMenuApiController::class, 'destroyMenu']);
        Route::post('/mega-menu/menus/{menu}/duplicate', [\App\Http\Controllers\Admin\MegaMenuApiController::class, 'duplicateMenu']);
        Route::get('/mega-menu',              [\App\Http\Controllers\Admin\MegaMenuApiController::class, 'show']);
        Route::post('/mega-menu',              [\App\Http\Controllers\Admin\MegaMenuApiController::class, 'store']);
        Route::post('/mega-menu/reorder',      [\App\Http\Controllers\Admin\MegaMenuApiController::class, 'reorder']);
        Route::post('/mega-menu/{item}/move',  [\App\Http\Controllers\Admin\MegaMenuApiController::class, 'move']);
        Route::post('/mega-menu/{item}',       [\App\Http\Controllers\Admin\MegaMenuApiController::class, 'update']);
        Route::post('/mega-menu/{item}/delete', [\App\Http\Controllers\Admin\MegaMenuApiController::class, 'destroy']);

        // Appearance → Cart panel.
        Route::get('/cart-panel',  [\App\Http\Controllers\Admin\CartPanelApiController::class, 'show']);
        Route::post('/cart-panel', [\App\Http\Controllers\Admin\CartPanelApiController::class, 'save']);

        Route::get('/newsletter',         [\App\Http\Controllers\Admin\NewsletterApiController::class, 'show']);
        Route::post('/newsletter',        [\App\Http\Controllers\Admin\NewsletterApiController::class, 'save']);
        Route::get('/newsletter/export',  [\App\Http\Controllers\Admin\NewsletterApiController::class, 'export']);

        Route::get('/product-styles',  [\App\Http\Controllers\Admin\ProductStylesApiController::class, 'show']);
        Route::post('/product-styles', [\App\Http\Controllers\Admin\ProductStylesApiController::class, 'save']);

        // Header: every part, grouped into tabs.
        Route::get('/header',  [\App\Http\Controllers\Admin\HeaderApiController::class, 'show']);
        Route::post('/header', [\App\Http\Controllers\Admin\HeaderApiController::class, 'save']);
        Route::get('/site-search',  [\App\Http\Controllers\Admin\SiteSearchApiController::class, 'show']);
        Route::post('/site-search', [\App\Http\Controllers\Admin\SiteSearchApiController::class, 'save']);
        // Store -> Site Search -> Custom Search: products added to chosen searches.
        require __DIR__.'/search-boosts-admin.php';
        // Marketing Emails -> Sender: the separate bulk email server.
        require __DIR__.'/bulk-sender-admin.php';

        // Mobile menu sheet: appearance and behaviour.
        Route::get('/mobile-menu',  [\App\Http\Controllers\Admin\MobileMenuApiController::class, 'show']);
        Route::post('/mobile-menu', [\App\Http\Controllers\Admin\MobileMenuApiController::class, 'save']);

        // Product page modules: visibility per device.
        Route::get('/product-page',  [\App\Http\Controllers\Admin\ProductPageApiController::class, 'show']);
        Route::post('/product-page', [\App\Http\Controllers\Admin\ProductPageApiController::class, 'save']);
        // 2.60.367: "Make all share pictures now" on the Share · Link preview
        // card tab. Its own capability, shareimages.make.
        require __DIR__.'/share-images-admin.php';

        // Demo content on/off. Displays only; stores nothing.
        Route::get('/demo',  [\App\Http\Controllers\Admin\DemoApiController::class, 'show']);
        Route::post('/demo', [\App\Http\Controllers\Admin\DemoApiController::class, 'save']);

        // Homepage sections: visibility per device, order and grid skins.
        Route::get('/homepage',  [\App\Http\Controllers\Admin\HomepageApiController::class, 'show']);
        Route::post('/homepage', [\App\Http\Controllers\Admin\HomepageApiController::class, 'save']);
        Route::post('/homepage/layout', [\App\Http\Controllers\Admin\HomepageApiController::class, 'applyLayout']);

        // Appearance → Homepage content (Phase 15). The WORDS on the homepage,
        // as opposed to which of its sections appear, which the three routes
        // above already own. Same guarded group: it writes the settings the
        // storefront reads for the hero, the About paragraph and the ticker.
        require __DIR__.'/homepage-content-admin.php';

        /*
         * Appearance -> Homepage -> Preview (Lane P1). The only route in this
         * group that RENDERS THE STOREFRONT rather than answering about it: it
         * runs HomeController and store/home.blade.php against the arrangement
         * currently on the operator's screen, and writes nothing -- the reader
         * it hands the renderer throws on save(), which is asserted rather than
         * intended.
         *
         * Mounted here for the reason the block above gives: the /homepage/
         * prefix is what the existing ['*','admin-api/homepage/**',
         * 'content.manage'] rule covers, and AdminCapabilityMapTest fails a
         * route that falls through to the closed owner-only default.
         *
         * A POST because the arrangement travels in the body and can be large,
         * not because it changes anything.
         */
        require __DIR__.'/homepage-preview-admin.php';

        /*
         * Live editing of a homepage section, from the picture of it -- Lane HL.
         * Beside the preview above because it is built on it: the same reader,
         * the same renderHome(), with the selection hook switched on. Its
         * package ships 2027_03_21_000000_clear_caches_homepage_live, because
         * a route this file adds does nothing until the compiled route cache
         * is cleared.
         */
        require __DIR__.'/homepage-live-admin.php';
        require __DIR__.'/homepage-hub-admin.php';
        require __DIR__.'/occasion-banner-admin.php';
        require __DIR__.'/gift-strip-admin.php';

        // Storefront settings, grouped into tabs.
        Route::get('/ecommerce',  [\App\Http\Controllers\Admin\EcommerceApiController::class, 'show']);
        Route::post('/ecommerce', [\App\Http\Controllers\Admin\EcommerceApiController::class, 'save']);

        // Quantity bundle tiers.
        Route::get('/bundles',  [\App\Http\Controllers\Admin\BundleApiController::class, 'show']);
        Route::post('/bundles', [\App\Http\Controllers\Admin\BundleApiController::class, 'save']);

        // Product-grid skin + columns.
        Route::get('/layout',  [\App\Http\Controllers\Admin\LayoutApiController::class, 'show']);
        Route::post('/layout', [\App\Http\Controllers\Admin\LayoutApiController::class, 'save']);

        Route::get('/pages/store', [\App\Http\Controllers\Admin\PagesApiController::class, 'store']);
        Route::get('/pages/user',  [\App\Http\Controllers\Admin\PagesApiController::class, 'user']);

        /*
         * Pages → User pages → Edit (Lane S9). The four endpoints behind the
         * editor for the seven content pages, mounted directly under the list
         * route they extend and inside the same guarded group, each carrying
         * `pages.manage`.
         *
         * It offers no create and no delete, and that is a finding rather than a
         * gap: those seven pages are seven LITERAL routes in this file carrying
         * ->defaults('slug', …), and the site-root catch-all reaches
         * PageController::post(), which queries Post only. A page created at any
         * other slug is a row no request can reach — Demo Pages already writes
         * four such rows, published, and all four 404.
         */
        require __DIR__.'/page-editor-admin.php';
        require __DIR__.'/page-banners-admin.php';   // Pages → Page banners (Lane SS)
        require __DIR__.'/page-header-admin.php';    // Pages → Page header (Lane PH)
        require __DIR__.'/category-header-admin.php'; // Category "Edit header" panel (Lane CH)
        require __DIR__.'/pagination-admin.php';      // Catalog → Pagination (Lane PG)
        require __DIR__.'/not-found-page-admin.php';  // Safety → 404 page (Lane NF)
        require __DIR__.'/contact-inquiries-admin.php';  // Store → Inquiries (Lane CT)
        require __DIR__.'/site-analytics-admin.php';  // Analytics (Lane AN)

        // Core Updates panel (JSON). Sits alongside the standalone page, which
        // stays as the fallback for when the admin bundle itself is broken.
        Route::get('/updates',                    [\App\Http\Controllers\Admin\UpdateApiController::class, 'status']);
        Route::post('/updates/check',             [\App\Http\Controllers\Admin\UpdateApiController::class, 'check']);
        Route::post('/updates/apply',             [\App\Http\Controllers\Admin\UpdateApiController::class, 'apply']);
        Route::post('/updates/cancel',            [\App\Http\Controllers\Admin\UpdateApiController::class, 'cancel']);
        Route::post('/updates/restore/{backup}',  [\App\Http\Controllers\Admin\UpdateApiController::class, 'restore']);
        Route::get('/updates/{release}/download', [\App\Http\Controllers\Admin\UpdateApiController::class, 'download']);
        Route::post('/updates/admin-path',        [\App\Http\Controllers\Admin\UpdateApiController::class, 'adminPath']);

        Route::get('/stats',                 [AdminController::class, 'stats']);
        Route::get('/products',              [AdminController::class, 'products']);
        Route::get('/products/{id}',         [AdminController::class, 'getProduct']);
        Route::put('/products/{id}',         [AdminController::class, 'updateProduct']);
        Route::post('/inventory',            [AdminController::class, 'saveInventory']);
        Route::get('/analytics',             [AdminController::class, 'analytics']);
        Route::get('/search-terms',          [\App\Http\Controllers\Admin\SearchTermsApiController::class, 'index']);
        Route::get('/users',                 [AdminController::class, 'users']);
        Route::post('/users',                [AdminController::class, 'createUser']);
        Route::put('/users/{id}',            [AdminController::class, 'updateUser']);
        Route::delete('/users/{id}',         [AdminController::class, 'deleteUser']);
        require __DIR__.'/admin-roles.php';   // Platform → Users & Roles → Roles / Members (Lane RL)
        require __DIR__.'/owner-app-admin.php';   // Users & Roles → Owner app: access, PINs, devices (Lane MAC)
        Route::get('/settings',              [AdminController::class, 'settings']);
        Route::put('/settings',              [AdminController::class, 'updateSettings']);
        Route::get('/reviews',               [AdminController::class, 'reviews']);
        Route::put('/reviews/{id}',          [AdminController::class, 'updateReview']);
        Route::post('/reviews/bulk',         [AdminController::class, 'bulkReviews']);

        // Store → Reviews → All Reviews. Required AFTER the three routes above,
        // and on deliberately distinct paths: Laravel dispatches the first
        // match, so an identical method+URI here would be dead code that still
        // looked wired. Inside this group because the list returns author_email
        // and the detail view returns the reviewer's IP.
        require __DIR__.'/reviews-admin.php';

        // Store → Reviews → Review Settings: the screen for the sr_* keys the
        // product page has always read and nothing has ever written. On
        // /admin-api/review-settings, NOT /admin-api/reviews/settings — the
        // Route::put('/reviews/{id}') above is untyped and unconstrained, so
        // it matches "settings" as an id and this file would never be reached.
        require __DIR__.'/review-settings-admin.php';

        // Store → Reviews → Bulk Add / Bulk Likes. On /admin-api/review-bulk/*
        // rather than nested under /reviews/, for the same reason the review
        // settings routes are: the PUT /reviews/{id} below is untyped and
        // unconstrained and would swallow a nested path as an id.
        require __DIR__.'/review-bulk-admin.php';

        // Store → Reviews → Export/Import, Badge Themes, Rating Capsule and
        // Assign/Duplicate. Same prefix reasoning as the two above: kept off
        // /reviews/ so the untyped PUT /reviews/{id} cannot swallow them.
        require __DIR__.'/reviews-screens-admin.php';
        Route::get('/customers',             [AdminController::class, 'customers']);
        Route::get('/quiz-leads',            [AdminController::class, 'quizLeads']);

        /*
         * The write half of Quiz Leads — marking a lead contacted or closed.
         * Its own file, like the other admin route groups, so a lane can add
         * to it without touching this one. It must sit INSIDE this admin-api
         * group: the routes carry no middleware of their own, and outside the
         * group they would be public writes to the leads table.
         */
        require __DIR__ . '/quiz-leads-admin.php';

        /*
         * Settings → Site address: which address is the shop's real one, which
         * old ones forward to it, and whether this install is public at all.
         * Inside this group for the same reason the line above is: the routes
         * carry no middleware of their own, and outside it a POST would be an
         * unauthenticated write that could point the shop at another domain.
         */
        require __DIR__.'/site-address-admin.php';

        /*
         * The same group and the same reason, one step further: this one
         * WRITES .env. Outside an authenticated admin group it would be an
         * unauthenticated repoint of every email and webhook URL this shop
         * emits. It is deliberately absent from AdminCapabilities, which is
         * the strictest setting available rather than an oversight -- that map
         * fails closed, so an unmapped admin route refuses every role but the
         * owner. Naming a capability could only widen it.
         */
        require __DIR__.'/site-url-admin.php';
        require __DIR__.'/domain-switch-admin.php';   // Platform → Domain switch (Lane DW)

        /*
         * Appearance -> Set -> Desktop / Mobile (Lane SA). Inside this group
         * for the reason the two above it are: the POST rewrites what every
         * shopper sees in the cart drawer, on the cart page and in the
         * checkout summary, and /api/* on this shop is unauthenticated.
         * Capability `setappearance.manage`; the map fails closed.
         */
        require __DIR__.'/set-appearance-admin.php';

        Route::get('/orders',                [AdminController::class, 'orders']);
        Route::get('/orders/{id}',           [AdminController::class, 'order']);
        Route::get('/orders/{id}/detail',    [\App\Http\Controllers\Admin\AdminOrderController::class, 'show']);
        Route::post('/orders/{id}/notes',    [\App\Http\Controllers\Admin\AdminOrderController::class, 'addNote']);
        Route::post('/orders/{id}/refund',   [\App\Http\Controllers\Admin\AdminOrderController::class, 'refund']);
        Route::post('/orders/{id}/items',    [\App\Http\Controllers\Admin\AdminOrderController::class, 'addItem']);
        Route::put('/orders/{id}/items/{itemId}',    [\App\Http\Controllers\Admin\AdminOrderController::class, 'updateItem']);
        Route::delete('/orders/{id}/items/{itemId}', [\App\Http\Controllers\Admin\AdminOrderController::class, 'removeItem']);
        Route::delete('/orders/{id}',        [\App\Http\Controllers\Admin\AdminOrderController::class, 'trash']);
        Route::post('/orders/{id}/restore',  [\App\Http\Controllers\Admin\AdminOrderController::class, 'restore']);
        Route::put('/orders/{id}/address',   [\App\Http\Controllers\Admin\AdminOrderController::class, 'updateAddress']);
        Route::post('/orders/{id}/action',   [\App\Http\Controllers\Admin\AdminOrderController::class, 'runAction']);
        Route::put('/orders/{id}/status',    [AdminController::class, 'updateOrderStatus']);
    });
});

/*
|------------------------------------------------------------------------------
| KBB Phase 0 + Phase 1
|------------------------------------------------------------------------------
*/

use App\Http\Controllers\Store\CustomerAuthController;
/*
 * DELETED: /_design-check, the Phase 1 design check.
 *
 * Its own comment said "Delete when Phase 2 lands." This shop is at Phase 20.
 * It answered 200 to anybody, carried `<meta name="robots" content="index,
 * follow">` and a self-canonical, named the theme directory, rendered eight
 * real products, and was mentioned in neither robots.txt nor the sitemap --
 * so it was a developer page actively asking to be indexed.
 *
 * This is not a noindex job. docs/SEO-FEATURE-MATRIX.md lists crawl hygiene as
 * something this shop WINS on against the competitor -- "we publish no second
 * machine-readable address per listing", with a note that nobody should fix a
 * problem we do not have. We had one. Noindexing a page marked for deletion
 * eighteen phases ago would keep the page and the drift.
 */

// Customer accounts. Paths match the live site exactly so no existing link,
// bookmark or email breaks at cutover.
//
// Split into three groups by who should actually reach them — this used to
// be one guest:customer group covering everything, which meant a logged-in
// customer was redirected away from every single one of their own account
// pages (confirmed directly: a real authenticated request to
// /my-account/orders came back a 302 to the homepage, not the order list).
// index() itself already branches on auth state internally to show either
// the dashboard or the login form, which is what exposed the mismatch —
// the route-level middleware was fighting the controller's own logic.
Route::get('/my-account', [\App\Http\Controllers\Store\AccountController::class, 'index'])->name('account');
Route::get('/track-my-order', [\App\Http\Controllers\Store\AccountController::class, 'track'])->name('account.track');
// Quiqup delivery timeline refresh: /track-my-order/live (signed, throttled) and /my-account/orders/{id}/live (auth:customer inside). Top level on purpose. (Quiqup P3)
require __DIR__.'/quiqup-timeline.php';
Route::get('/my-account/forgot', [\App\Http\Controllers\Store\AccountController::class, 'forgot'])->name('account.forgot');

Route::middleware('auth:customer')->group(function () {
    Route::get('/my-account/orders', [\App\Http\Controllers\Store\AccountController::class, 'orders'])->name('account.orders');
    Route::get('/my-account/orders/{id}', [\App\Http\Controllers\Store\AccountController::class, 'orderDetail'])->name('account.order');
    // Address book. `edit-address` keeps the live site's own path so existing
    // links and the account panel keep working; the CRUD paths are new.
    Route::get('/my-account/edit-address', [\App\Http\Controllers\Store\AddressController::class, 'index'])->name('account.addresses');
    Route::get('/my-account/edit-address/{id}', [\App\Http\Controllers\Store\AddressController::class, 'edit'])
        ->whereNumber('id')->name('account.addresses.edit');
    Route::post('/my-account/addresses', [\App\Http\Controllers\Store\AddressController::class, 'store'])->name('account.addresses.store');
    Route::post('/my-account/addresses/{id}', [\App\Http\Controllers\Store\AddressController::class, 'update'])
        ->whereNumber('id')->name('account.addresses.update');
    Route::post('/my-account/addresses/{id}/delete', [\App\Http\Controllers\Store\AddressController::class, 'destroy'])
        ->whereNumber('id')->name('account.addresses.delete');
    Route::post('/my-account/addresses/{id}/default', [\App\Http\Controllers\Store\AddressController::class, 'makeDefault'])
        ->whereNumber('id')->name('account.addresses.default');
    // (Lane ACC) My account -> Profile & password.
    require __DIR__.'/account-profile.php';
});

Route::middleware('guest:customer')->group(function () {
    Route::post('/my-account/login', [CustomerAuthController::class, 'login'])->name('customer.login');
    // Throttled: the 'unique:customers,email' rule makes an anonymous POST a
    // definitive yes/no on whether an address already shops here. The arithmetic
    // human-check (account_check, on by default) already makes that slow rather
    // than free; this makes bulk enumeration impractical without changing the
    // wording a real shopper sees. Found by Lane Z.
    Route::post('/my-account/register', [CustomerAuthController::class, 'register'])
        ->middleware('throttle:10,1')
        ->name('customer.register');
});

Route::post('/my-account/logout', [CustomerAuthController::class, 'logout'])
    ->middleware('auth:customer')
    ->name('customer.logout');

/*
|------------------------------------------------------------------------------
| In-app updater
|------------------------------------------------------------------------------
|
| The health endpoint is public but token-guarded: the update runner calls it
| over HTTP from a separate process to check the site still boots. It reveals
| nothing beyond "yes, I started".
|
*/

use App\Http\Controllers\Admin\UpdateController;

Route::middleware(['auth:admin'])->prefix($adminPath)->group(function () use ($adminPath) {
    // The standalone updates page is retired — there is one Updates screen now,
    // inside the console. This redirects rather than 404s so old bookmarks and
    // the sidebar link both land in the right place.
    //
    // ?fallback=1 still reaches it. That is deliberate: the panel lives inside
    // the admin bundle, and if that bundle ever fails to load you still need
    // somewhere to install the update that fixes it. Same reasoning as
    // kbb-recover.php — the tool that saves you cannot depend on the thing that
    // is broken.
    Route::get('/updates', function (\Illuminate\Http\Request $request) {
        if ($request->query('fallback') === '1') {
            /*
             * $request, not nothing. index() has been typed
             * `index(Request $request)` since the baseline commit, and this
             * call has passed no argument for just as long -- so the page that
             * exists FOR the case where the admin bundle is broken has
             * answered 500 (ArgumentCountError) its whole life. Found by Lane
             * B while photographing the signing banner, which is the only
             * reason anybody loaded it.
             */
            return app(UpdateController::class)->index($request);
        }

        return redirect(\App\Support\Url::redirect('/' . \App\Services\AdminPathService::current()) . '?go=updates');
    })->name('admin.updates');
    Route::post('/updates/upload', [UpdateController::class, 'upload'])->name('admin.updates.upload');
    Route::post('/updates/apply', [UpdateController::class, 'apply'])->name('admin.updates.apply');
    Route::post('/updates/cancel', [UpdateController::class, 'cancel'])->name('admin.updates.cancel');
    Route::post('/updates/{release}/rollback', [UpdateController::class, 'rollback'])->name('admin.updates.rollback');
    Route::get('/updates/{release}/download', [UpdateController::class, 'download'])->name('admin.updates.download');
    Route::post('/admin-path', [\App\Http\Controllers\Admin\AdminPathController::class, 'update'])->name('admin.path.update');
});

/*
 * The health endpoint the updater calls to decide whether to keep an update.
 *
 * It used to be the closure that stood here, and that closure ran SELECT 1 and
 * returned JSON. It never rendered a page -- which is why 2.60.260, a package
 * that removed a class every product tile resolves out of the container, passed
 * its post-update check and was kept, with the home page, /shop, every category
 * and every product page answering 500 behind it.
 *
 * Same URI, same route name, same token gate, so CanonicalHost::EXEMPT_PREFIXES,
 * CheckRedirects and RootSlugCollisionTest all still hold.
 */
require __DIR__.'/update-health.php';

// Brands. All three of these URLs existed in the app and none resolved: the
// homepage links to /brands/ twice, MenuDemo builds /korean-skincare-brands/
// and /brand/{slug}/ for the mega menu, and the fallback just 404s. /brands/
// becomes the real page because the homepage already treated it as one; the
// other two 301 to it and to the filtered listing respectively, so the same
// catalogue is not served under three addresses.
// Superseded in 2.60.109: the owner confirmed /korean-skincare-brands/ is the
// live address, so it became the directory and /brands/ became the redirect.
// Both, plus the per-brand page, are in routes/kbb-brands-blog.php.

// Gift wrapping toggle. Writes the choice to the session and returns fresh
// totals, so every path that recomputes them -- this, the rates endpoint, a
// full reload -- reads one server-side source rather than trusting a number
// the browser worked out.
Route::post('/checkout/gift', [\App\Http\Controllers\Store\CheckoutController::class, 'gift'])->name('checkout.gift');

// Quick view -- returns a rendered HTML fragment for the grid-card modal.
Route::get('/quick-view/{id}', [\App\Http\Controllers\Store\QuickViewController::class, 'show'])
    ->whereNumber('id')->name('quick.view');

/**
 * Catches every path that matches no route at all — most real WordPress
 * URLs during the migration, since the URL structure itself often changed,
 * not just individual slugs. Just raises a real 404; the redirect check
 * itself happens in AppServiceProvider's exception-handler registration,
 * which catches this 404 (and every other one, from any source) in one
 * place rather than needing this route wrapped in middleware that turned
 * out not to reliably run.
 */
Route::fallback(function () {
    abort(404);
});

/*
 * The order-received page's "finish your account" form. Top level, inside the
 * web group: it is posted by a shopper, so it needs the session and the CSRF
 * token, not the admin-api guard. Registered before the Phase 9 file because
 * that one ends in a catch-all root-segment route.
 */
require __DIR__.'/order-received.php';
// (3 Dec 2026) the order-received page's address check.
require __DIR__.'/order-address.php';

/*
 * Customer password reset and email verification. Top level, in the web group:
 * these are storefront forms needing the session and CSRF, not the admin guard.
 * Before the Phase 9 file for the same reason as the line above — that one ends
 * in a catch-all root-segment route.
 */
require __DIR__.'/auth-customer.php';

/*
 * The cart page's delivery address: read the shopper's saved list, save a new
 * one, choose which to deliver to.
 *
 * NOT in routes/api.php, and that is the whole point. Everything under /api/*
 * on this shop is unauthenticated -- an address endpoint there would hand any
 * visitor somebody's home address for the cost of guessing an id. These carry
 * the customer guard and check ownership on every row, and a row that is not
 * yours answers 404 rather than 403, because a 403 confirms the row exists and
 * turns sequential ids into a customer list.
 *
 * A signed-out shopper's chosen address lives in the session
 * (App\Support\CartAddressState) and touches no table: a guest who has not
 * bought anything is not a customer record waiting to happen.
 */
require __DIR__ . '/cart-address.php';

// "Buy these together" on the product page (Lane RB): the add-all endpoint
// and the product-view beacon, both on the web stack with CSRF.
require __DIR__.'/buy-together.php';
require __DIR__.'/instant-nav.php';   // Appearance -> Site layout -> Page speed: "Recently viewed" written when a fetched-ahead page is really opened (Lane SP)
require __DIR__.'/cart-trail.php';    // Cart Tracking -> each cart: where the shopper went and left (Lane CJ)

/*
 * Newsletter confirmation and unsubscribe. Same group and the same reasoning as
 * the file above -- a shopper opens these from their own inbox, so the admin
 * guard would 302 every one of them, and the two POSTs are the acting half of a
 * GET-then-POST pair that needs the web group's session and CSRF. Before the
 * Phase 9 file, which ends in a catch-all root-segment route.
 *
 * Not in routes/api.php: everything there is unauthenticated by design and is
 * the group CLAUDE.md records as having leaked three times. These must be
 * reachable without a login AND carry CSRF, which only this group gives.
 */
require __DIR__.'/newsletter-public.php';
require __DIR__.'/contact-form.php';      // Contact page inquiry form (Lane CT); web group for the session and CSRF
require __DIR__.'/site-app-push.php';   // App → Site App: the shop app's notification ask (Lane NT); web group for the session and CSRF

/*
 * Back-in-stock alerts, basket reminders, and the one page that turns any of
 * this shop's marketing mail off. Same group and the same reasoning again, with
 * one addition of its own: /cart/remind-me reads the CART COOKIE to decide
 * whose basket it is talking about, so it needs the web group's session, not
 * merely its CSRF. Before the Phase 9 file, which ends in a catch-all
 * root-segment route.
 */
require __DIR__.'/outbound-public.php';

/*
 * Adding a browsed product from the checkout page. Web group: it is posted by a
 * shopper and needs the session and CSRF. Before the Phase 9 file, which ends in
 * a catch-all root-segment route.
 */
require __DIR__.'/checkout-browsed.php';

/*
 * Changing a line's quantity from the checkout summary, in place. Same group
 * and the same reasoning as the file above: posted by a shopper, so it needs
 * the session and CSRF, and it must come before the Phase 9 catch-all.
 */
require __DIR__.'/checkout-line.php';

/*
 * ▲ THE CARD FORM'S TWO REPORTS, AND THIS LINE WAS MISSING FOR TWELVE DAYS.
 *
 * Lane FU shipped routes/checkout-card.php on 17 September with the require
 * line written in its own header, the way this project asks, and the line was
 * never added. So POST /checkout/card/paid and POST /checkout/card/abandon
 * answered 405 on the live shop, for the TYPED CARD as well as for the wallets
 * -- partials/checkout/stripe-elements.blade.php:72-73 and
 * partials/checkout/express-wallets.blade.php:139-140 both post to them.
 *
 * WHAT IT COST, and it is not what it looks like. No money was ever at risk:
 * the webhook banks the payment and has been carrying that load alone. What
 * broke is the OTHER half. A declined payment posts to /card/abandon inside a
 * try/catch, which swallowed the 405 -- so nothing put the basket back to
 * `active`, nothing returned the stock to the shelf, and nothing cancelled the
 * intent. The shopper was told the payment failed and handed an empty bag,
 * with the units still held and a confirmable intent still live at Stripe
 * against an order the shop had given up on.
 *
 * Found by Lane WAL2 writing tests for that exact failure path and getting 405
 * where it expected 200 -- which is the whole argument for testing the sad
 * path. It had been invisible for twelve days because every SUCCESSFUL payment
 * still completes.
 *
 * Top level and inside the `web` group: both endpoints need the session and
 * CSRF, and they read THIS visitor's basket by CartService's cookie.
 */
require __DIR__.'/checkout-card.php';

/*
 * What the wallet sheet is allowed to say (Lane WAL). web.php and not api.php,
 * for the reason checkout-card.php records: the endpoint reads THIS visitor's
 * basket, identified by CartService's cookie, and Laravel 11's api.php carries
 * neither session nor cookie middleware. The total on an Apple Pay or Google
 * Pay sheet may not be a figure the browser worked out.
 */
require __DIR__.'/wallet-checkout.php';
require __DIR__.'/checkout-sign-in.php';   // Checkout -> "Sign in" window: quick login and forgot password (Lane CO)

/*
 * The two reports the card form on /checkout/ makes after a payment: that the
 * bank approved it, and that the shopper gave up on it. Same group and the same
 * reasoning again, and here the session is not merely convenient — it is the
 * only thing that authorises either call. Both are refused outright on a
 * request whose session does not name the order being asked about, so a group
 * without session middleware would refuse every one of them.
 */

/*
 * The loopback call that keeps a background import going (Lane GO). Top level
 * in the web group, NOT inside admin-api and NOT in routes/api.php: it is made
 * by this server with no session, because the owner has closed the tab, and its
 * own file's header is the argument for every part of that. It excludes CSRF at
 * the route because the caller has no token to carry. Two path segments, so the
 * Phase 9 root-segment catch-all below cannot reach it — but registered before
 * it all the same.
 */
require __DIR__.'/import-chain.php';

// The email kit (Lanes RM, EM): GET /mail/view/{token} -- "View this email in
// your browser" -- and the Outfit font every email asks for. Public, outside
// every group: both are opened from an inbox by someone not signed in.
require __DIR__.'/mail-kit.php';
require __DIR__.'/marketing-public.php';   // unsubscribe and click links in marketing emails (Lane MK)
require __DIR__.'/marketing-open-public.php';   // the open pixel of marketing emails (Lane ER)
require __DIR__.'/review-request-public.php';   // the review request email's page and its unsubscribe (Lane RV)

/*
 * Required last, and that placement is load-bearing. The final route in this
 * file matches a single path segment at the site root -- the shape of every
 * storefront URL there is -- so registration order is what keeps /cart reaching
 * CartController instead of being read as an article called "cart".
 *
 * PageController::slugPattern() refuses reserved first segments independently,
 * so the guard does not rest on order alone. RootSlugCollisionTest walks the
 * router as actually registered and fails on any unreserved static segment.
 */
require __DIR__ . '/kbb-brands-blog.php';
