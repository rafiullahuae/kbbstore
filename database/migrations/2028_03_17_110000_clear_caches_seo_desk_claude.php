<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;

/*
 * (17 Dec 2026) "Connect Claude": the key routes (admin-api/seo-desk/key) and Claude's door (seo-desk/v1/round, /notes) join the route table. Clears compiled views, routes,
 * config, services and opcache so the route table picks it up at once. Same body as every clear_caches_*.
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
            echo "Cleared {$cleared} compiled files; Claude can reach the SEO Desk.\n";
        }
    }

    public function down(): void {}
};
