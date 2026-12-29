<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;

/*
 * Lane TOC adds the "In this article" contents panel to every article page and
 * two admin routes for its switch (GET/POST /admin-api/post-editor-settings,
 * Content -> Blog Posts). Without this the compiled route cache keeps serving
 * the old table and the switch 404s, and opcache / the compiled views could
 * keep the old article page. Same body as every clear_caches_*.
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
            echo "Cleared {$cleared} compiled files; the article contents panel and its switch are live.\n";
        }
    }

    public function down(): void {}
};
