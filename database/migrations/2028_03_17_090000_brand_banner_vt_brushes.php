<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Brand banners: the VT PDRN Reedle Shot brush hair serum showed its brush
 * cropped -- most of the white bristles under the teal cap were missing (the
 * owner, 17 December 2026: "this product is cropped from the downside it's
 * white brushes"). The first cut-out lost them with the white background.
 *
 * The new picture ships under its OWN name (p-vt-hair-2.webp), so no cached copy
 * of the old one (browser, CDN, img-cache variants) can keep showing the
 * cropped brush. It is cut from the clearer photo the owner sent the same day,
 * and is switched in only where the banner still uses the old
 * picture: a picture the owner chose himself is left alone.
 */
return new class extends Migration
{
    private const OLD = 'uploads/brand-banners/p-vt-hair.webp';

    private const NEW = 'uploads/brand-banners/p-vt-hair-2.webp';

    public function up(): void
    {
        $this->ship();

        if (! Schema::hasTable('brand_banners')) {
            return;
        }

        DB::table('brand_banners')->where('image', self::OLD)
            ->update(['image' => self::NEW, 'image_w' => 649, 'image_h' => 1131, 'updated_at' => now()]);
    }

    public function down(): void {}

    private function ship(): void
    {
        try {
            $src = resource_path('brand-banners/p-vt-hair-2.webp');
            $dest = rtrim(public_path(), '/').'/'.self::NEW;
            $dir = dirname($dest);

            if (! is_file($src) || (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir))) {
                return;
            }

            $tmp = $dest.'.'.getmypid().'.part';

            if (! @copy($src, $tmp) || ! @rename($tmp, $dest)) {
                @unlink($tmp);

                return;
            }

            @chmod($dest, 0644);

            if (class_exists(\App\Support\MediaRegistrar::class)) {
                \App\Support\MediaRegistrar::record(self::NEW, 'p-vt-hair-2.webp', 'image/webp');
            }

            if (\App\Support\ImageVariants::available()) {
                \App\Support\ImageVariants::generate('/'.self::NEW);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
};
