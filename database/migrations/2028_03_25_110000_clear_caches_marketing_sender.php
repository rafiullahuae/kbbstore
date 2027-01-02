<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;

/*
 * Growth & Marketing -> Marketing Emails -> Sender adds admin routes
 * (routes/search-boosts-admin.php), so the compiled route cache on the live
 * host is cleared, as every package that adds a route does, or the new screen
 * would answer 404 until someone cleared it by hand.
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
            base_path('bootstrap/cache/events.php'),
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
            echo "Cleared {$cleared} compiled files; the marketing email Sender is live.\n";
        }
    }

    public function down(): void
    {
    }
};
