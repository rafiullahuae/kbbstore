<?php
/*
 * Lane TOC: server ms, query count and settings-map reads for the article page
 * (and product/category/brand for the speed-freeze report), measured in-process
 * against the toc preview database. Run through tools/toc-measure.sh.
 */
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

$kernel = app(\Illuminate\Contracts\Http\Kernel::class);
$prod = \App\Models\Product::query()->where('status', 'publish')->value('slug');
$cat = \App\Models\Category::query()->value('slug');
$brand = \App\Models\Brand::query()->value('slug');
$paths = ['/blog/long-article/', '/ar/blog/long-article/', '/blog/short-article/',
    '/product/' . $prod . '/', '/product-category/' . $cat . '/', '/brand/' . $brand . '/'];
foreach ($paths as $k => $path) {
    // Follow a trailing-slash/canonical 301 once, so the page itself is measured.
    $first = $kernel->handle(Request::create($path));
    if ($first->isRedirect()) {
        $path = parse_url((string) $first->headers->get('Location'), PHP_URL_PATH);
    }
    $times = []; $q = 0; $reads = 0; $code = 0;
    for ($i = 0; $i < 8; $i++) {
        $n = 0; $r = 0;
        // A fresh PHP-FPM request: the process-level memos start empty, the
        // file cache is warm -- what the live shop serves on every page after the first.
        (function () { self::$memo = null; })->bindTo(null, \App\Models\Setting::class)();
        \App\Services\SettingsService::forgetMemo();
        \App\Services\Translation\TranslationStore::forgetMemo();
        DB::flushQueryLog();
        $l = function ($e) use (&$n, &$r) { $n++; if (str_contains($e->sql, '"settings"')) { $r++; } };
        DB::listen($l);
        $t = microtime(true);
        $res = $kernel->handle(Request::create($path));
        $times[] = (microtime(true) - $t) * 1000;
        $kernel->terminate(Request::create($path), $res);
        $code = $res->getStatusCode();
        app('events')->forget(\Illuminate\Database\Events\QueryExecuted::class);
        $q = $n; $reads = $r;
    }
    sort($times);
    printf("%-44s %d  median %6.1f ms  queries %3d  settings-table queries %d\n", $path, $code, $times[4], $q, $reads);
}
