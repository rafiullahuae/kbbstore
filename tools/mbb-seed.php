<?php

declare(strict_types=1);

/*
 * Lane MBB preview: Lane MCB/MCC's shop (tools/mcb-seed.php -- free gifts
 * live, the Medicube category with its c1 banner), then the Medicube BRAND's
 * banner seeded by this lane's own migration, exactly as the package does on
 * the live shop. Anua (or any other brand) is the "unchanged" comparison.
 *   sh tools/mbb-preview.sh 12180 -- never against a real database.
 */

require __DIR__.'/mcb-seed.php';

(require base_path('database/migrations/2028_03_06_100000_medicube_brand_sale_banner.php'))->up();
\Illuminate\Support\Facades\Cache::flush();
echo 'medicube brand banner: '.json_encode(array_keys(\App\Support\BrandSaleBanner::stored(app(\App\Services\SettingsService::class)->all())))."\n";
