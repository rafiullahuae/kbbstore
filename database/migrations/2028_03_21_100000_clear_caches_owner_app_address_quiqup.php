<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;

/*
 * 2.60.736 adds Edit address on any order and the rest of the Quiqup Delivery card to the owner app
 * (owner, 29 Dec 2026) with six owner-app routes, and adds no other
 * migration, so this one resets opcache and the compiled views: without
 * it the server could keep running the old copy. Same body as every
 * clear_caches_*.
 */
return new class extends Migration
{
    public function up(): void
    {
        $cleared = 0;

        foreach ([
            storage_path('framework/views/*.php'),
            base_path('bootstrap/cache/config.php'),
            base_path('bootstrap/cache/routes-*.php'),
            base_path('bootstrap/cache/services.php'),
            base_path('bootstrap/cache/packages.php'),
        ] as $pattern) {
            foreach (glob($pattern) ?: [] as $file) {
                if (is_file($file) && @unlink($file)) {
                    $cleared++;
                }
            }
        }

        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }

        if (app()->runningInConsole()) {
            echo "Cleared {$cleared} compiled files; owner app Edit address and Quiqup cancel, re-book, refresh and label are live.\n";
        }
    }

    public function down(): void {}
};
