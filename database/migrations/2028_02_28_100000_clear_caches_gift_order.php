<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;

/*
 * Lane GRD: Free gifts -- two new routes (POST free-gifts/ranges/{id}/move, routes/free-gifts-admin.php; POST {app}/api/gifts/ranges/{id}/move,
 * routes/owner-app.php): a gift moves up or down inside its box on Ranges & gifts, desk and phone. Clears compiled views, routes, config, services
 * and opcache so all of it shows at once. Same body as every clear_caches_*.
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
            echo "Cleared {$cleared} compiled files; Free gifts -> gift order (up / down) is ready.\n";
        }
    }

    public function down(): void {}
};
