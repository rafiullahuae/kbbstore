<?php

declare(strict_types=1);

/*
 * Lane MCB: server ms, query count and settings-map reads for a page, served
 * through the HTTP kernel in this process (the preview's database), median of
 * MCB_RUNS warm runs. Run in tools/mcb-preview.sh's environment:
 *   MCB_PATHS="/collections/medicube/ /collections/sunscreens/" php artisan tinker --execute="require 'tools/mcb-measure.php';"
 */

use Illuminate\Cache\Events\CacheHit;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

$runs = (int) (getenv('MCB_RUNS') ?: 15);
$kernel = app(\Illuminate\Contracts\Http\Kernel::class);
$q = 0;
$reads = 0;
DB::listen(static function () use (&$q): void { $q++; });
Event::listen([CacheHit::class, CacheMissed::class], static function ($e) use (&$reads): void {
    if ($e->key === 'kbb.settings') {
        $reads++;
    }
});

foreach (preg_split('/\s+/', trim((string) getenv('MCB_PATHS'))) as $path) {
    $ms = [];
    $qs = [];
    $rs = [];
    $bytes = 0;
    $status = 0;
    for ($i = 0; $i < $runs + 2; $i++) {
        \App\Services\SettingsService::forgetMemo();
        app()->forgetScopedInstances();
        $q = 0;
        $reads = 0;
        $t = hrtime(true);
        $res = $kernel->handle($req = \Illuminate\Http\Request::create($path, 'GET'));
        $dt = (hrtime(true) - $t) / 1e6;
        $kernel->terminate($req, $res);
        if ($i >= 2) {
            $ms[] = $dt;
            $qs[] = $q;
            $rs[] = $reads;
        }
        $bytes = strlen((string) $res->getContent());
        $status = $res->getStatusCode();
    }
    sort($ms);
    printf("%-28s status %d  median %.1f ms  queries %s  settings-map reads %s  html %d B\n", $path, $status, $ms[intdiv(count($ms), 2)],
        implode('/', array_unique($qs)), implode('/', array_unique($rs)), $bytes);
}
