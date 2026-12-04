<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;

/*
 * (4 Dec 2026) "Ask to confirm address": POST /admin-api/orders/{id}/address-request (routes/order-address-request-admin.php)
 * and the customer's GET/POST /order-address (routes/order-address-link.php). Clears compiled views, routes, config, services and opcache so
 * both routes answer at once. Same body as every clear_caches_*.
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
            echo "Cleared {$cleared} compiled files; Orders -> Shipping -> Ask to confirm address is ready.\n";
        }
    }

    public function down(): void {}
};
