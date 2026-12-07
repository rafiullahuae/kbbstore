<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;

/**
 * Clear compiled caches for the Medicube brand sale banner (Lane MBB).
 *
 * Changed PHP (BrandSaleBanner, CategorySaleBanner, BrandController, PageBannersApiController, StorefrontAdminController) and the compiled views under
 * storage/framework/views and keyed by path, and changed PHP that opcache may
 * keep serving. No data is touched.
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
            echo "Cleared {$cleared} compiled files; the Medicube brand sale banner (Lane MBB) is ready.\n";
        }
    }

    public function down(): void {}
};
