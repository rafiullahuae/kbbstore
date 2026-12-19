<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;

/*
 * 2.60.726 adds the delivered tick on Store -> Orders and Quiqup in the owner app
 * (owner, 19 Dec 2026) with four owner-app routes, and adds no other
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
            echo "Cleared {$cleared} compiled files; the Quiqup delivered tick and the owner app Quiqup sheet are live.\n";
        }
    }

    public function down(): void {}
};
