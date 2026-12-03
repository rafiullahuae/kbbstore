<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;

/*
 * (Lane OLP, 3 Dec 2026) The landing page beside the Source chip: orders, carts, admin and owner app. Clears compiled views, routes,
 * config, services and opcache so the new list answer shows at once. Same body as every clear_caches_*.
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
            echo "Cleared {$cleared} compiled files; the landing pages are ready.\n";
        }
    }

    public function down(): void {}
};
