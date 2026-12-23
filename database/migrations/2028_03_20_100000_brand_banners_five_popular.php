<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Brand banners: five more, for popular brands that had none (the owner,
 * 23 Dec 2026: "5 more banners of the popular brands ... don't make for those
 * brands for which we have already"). Picked from this shop's own best-sellers
 * and the most-searched K-beauty names: COSRX, Beauty of Joseon, Laneige,
 * Dr. Althea and AXIS-Y.
 *
 * Added at the END of the rotation, switched ON (he asked for them), but only
 * for a product this shop has; a slug it does not have is skipped. A product
 * that already has a banner is left alone, so running this twice adds nothing.
 * Every value is written here: a migration may not read a class the same
 * package changes.
 */
return new class extends Migration
{
    private function rows(): array
    {
        return [
            ['slug' => 'cosrx-advanced-snail-96-mucin-power-essence-100ml', 'word' => 'REPAIR', 'title' => 'Advanced Snail 96 Mucin Power Essence', 'title_ar' => 'خلاصة المخاط الحلزوني 96 أدفانسد باور', 'description' => '96% snail secretion filtrate soaks in to repair a tired barrier, soften rough texture and leave skin bouncy and dewy. A lightweight essence for every skin type, morning and night.', 'description_ar' => '96% من خلاصة إفراز الحلزون تتغلغل لإصلاح حاجز البشرة المتعب وتنعيم الملمس الخشن، لتترك البشرة مرنة ونديّة. خلاصة خفيفة لكل أنواع البشرة صباحًا ومساءً.', 'side' => 'The cult glow essence.', 'side_ar' => 'خلاصة التوهج الأشهر.', 'tags' => ['96% Snail Mucin', 'Barrier Repair', 'All Skin Types'], 'tags_ar' => ['96% مخاط الحلزون', 'إصلاح الحاجز', 'لكل أنواع البشرة'], 'colors' => ['#f3ecdc', '#e7dbc0', '#3b2e14', '#9a7424', '#fcf9f1', '#dfcc9e'], 'image' => 'p-cosrx-snail.webp', 'small' => false, 'image_w' => 223, 'image_h' => 789, 'elements' => [['src' => 'uploads/brand-banners/lily.webp', 'iw' => 400, 'ih' => 300, 'x' => 60, 'y' => 8, 's' => 18, 'r' => 10, 'd' => 9, 'blur' => 1.5, 'op' => 0.85], ['src' => 'uploads/brand-banners/lotus.webp', 'iw' => 400, 'ih' => 233, 'x' => 28, 'y' => 66, 's' => 24, 'r' => -8, 'd' => 11, 'blur' => 0.0, 'op' => 1.0], ['src' => 'uploads/brand-banners/drop-b.webp', 'iw' => 120, 'ih' => 120, 'x' => 64, 'y' => 66, 's' => 11, 'r' => 0, 'd' => 9, 'blur' => 0.0, 'op' => 1.0], ['src' => 'uploads/brand-banners/drop-a.webp', 'iw' => 186, 'ih' => 188, 'x' => 30, 'y' => 10, 's' => 10, 'r' => 0, 'd' => 12, 'blur' => 1.6, 'op' => 0.8]]],
            ['slug' => 'beauty-of-joseon-relief-sun-rice-probiotics-spf50-pa-50ml', 'word' => 'SHIELD', 'title' => 'Relief Sun: Rice + Probiotics SPF50+', 'title_ar' => 'واقي الشمس ريليف صن: أرز + بروبيوتيك SPF50+', 'description' => 'SPF50+ PA++++ in a light, creamy texture with rice extract and grain probiotics. No white cast, no greasy film: just calm, moisturised skin under the sun.', 'description_ar' => 'حماية SPF50+ PA++++ بقوام كريمي خفيف مع خلاصة الأرز وبروبيوتيك الحبوب. بلا أثر أبيض ولا لمعة دهنية: بشرة هادئة ومرطبة تحت الشمس.', 'side' => 'Sun care, softly.', 'side_ar' => 'حماية من الشمس بلطف.', 'tags' => ['SPF50+ PA++++', 'Rice Extract', 'No White Cast'], 'tags_ar' => ['SPF50+ PA++++', 'خلاصة الأرز', 'بلا أثر أبيض'], 'colors' => ['#f5eee2', '#eadfca', '#45361e', '#a6824b', '#fdfaf5', '#e3d3b2'], 'image' => 'p-boj-sun.webp', 'small' => false, 'image_w' => 275, 'image_h' => 800, 'elements' => [['src' => 'uploads/brand-banners/peony.webp', 'iw' => 400, 'ih' => 317, 'x' => 58, 'y' => 6, 's' => 20, 'r' => 10, 'd' => 10, 'blur' => 1.6, 'op' => 0.85], ['src' => 'uploads/brand-banners/rose-cream.webp', 'iw' => 400, 'ih' => 361, 'x' => 29, 'y' => 64, 's' => 18, 'r' => -8, 'd' => 11, 'blur' => 0.0, 'op' => 1.0], ['src' => 'uploads/brand-banners/daisy.webp', 'iw' => 400, 'ih' => 219, 'x' => 61, 'y' => 68, 's' => 18, 'r' => 6, 'd' => 9, 'blur' => 0.0, 'op' => 1.0]]],
            ['slug' => 'laneige-lip-sleeping-mask-20g', 'word' => 'KISS', 'title' => 'Lip Sleeping Mask EX Berry', 'title_ar' => 'قناع الشفاه الليلي EX بالتوت', 'description' => 'An overnight lip mask with berry extracts, vitamin C and hyaluronic acid. Wake up to soft, smooth, plump-looking lips, with a sweet berry scent.', 'description_ar' => 'قناع ليلي للشفاه بخلاصات التوت وفيتامين C وحمض الهيالورونيك. استيقظي على شفاه ناعمة وملساء وممتلئة المظهر، بعطر توت حلو.', 'side' => 'Sleep on soft lips.', 'side_ar' => 'نامي على شفاه ناعمة.', 'tags' => ['Berry Extracts', 'Vitamin C', 'Hyaluronic Acid'], 'tags_ar' => ['خلاصات التوت', 'فيتامين C', 'حمض الهيالورونيك'], 'colors' => ['#fbdfe6', '#f4c3d0', '#5e1730', '#d0365f', '#fff6f8', '#f0adc0'], 'image' => 'p-laneige-lip.webp', 'small' => true, 'image_w' => 650, 'image_h' => 666, 'elements' => [['src' => 'uploads/brand-banners/berry1.webp', 'iw' => 162, 'ih' => 122, 'x' => 35, 'y' => 72, 's' => 9, 'r' => 0, 'd' => 7, 'blur' => 0.0, 'op' => 1.0], ['src' => 'uploads/brand-banners/rasp1.webp', 'iw' => 134, 'ih' => 122, 'x' => 61, 'y' => 78, 's' => 8, 'r' => -14, 'd' => 9, 'blur' => 0.0, 'op' => 1.0], ['src' => 'uploads/brand-banners/rasp1.webp', 'iw' => 134, 'ih' => 122, 'x' => 63, 'y' => 46, 's' => 7, 'r' => 12, 'd' => 11, 'blur' => 0.0, 'op' => 1.0], ['src' => 'uploads/brand-banners/rasp2.webp', 'iw' => 135, 'ih' => 127, 'x' => 60, 'y' => 12, 's' => 6.5, 'r' => 20, 'd' => 8, 'blur' => 1.2, 'op' => 0.85], ['src' => 'uploads/brand-banners/berry1.webp', 'iw' => 162, 'ih' => 122, 'x' => 37, 'y' => 16, 's' => 6, 'r' => 30, 'd' => 10, 'blur' => 2.0, 'op' => 0.8]]],
            ['slug' => 'dr-althea-345-relief-cream', 'word' => 'CALM', 'title' => '345 Relief Cream', 'title_ar' => 'كريم 345 ريليف', 'description' => '3 ingredients for blemishes, 4 to nourish and 5 to soothe, including niacinamide and centella. A light cream that calms redness and keeps skin clear and comfortable.', 'description_ar' => '3 مكونات للشوائب و4 للتغذية و5 للتهدئة، منها النياسيناميد والسنتيلا. كريم خفيف يهدّئ الاحمرار ويحافظ على بشرة صافية ومرتاحة.', 'side' => 'Calm, clear, comfortable.', 'side_ar' => 'هدوء. صفاء. راحة.', 'tags' => ['Niacinamide', 'Centella', 'Soothing'], 'tags_ar' => ['نياسيناميد', 'سنتيلا', 'مهدّئ'], 'colors' => ['#e2eef3', '#cbe0e8', '#163746', '#2f7590', '#f5fafc', '#b5d5e2'], 'image' => 'p-dr-althea.webp', 'small' => false, 'image_w' => 248, 'image_h' => 790, 'elements' => [['src' => 'uploads/brand-banners/ice.webp', 'iw' => 400, 'ih' => 357, 'x' => 62, 'y' => 58, 's' => 15, 'r' => 8, 'd' => 9, 'blur' => 0.0, 'op' => 1.0], ['src' => 'uploads/brand-banners/ice.webp', 'iw' => 400, 'ih' => 357, 'x' => 29, 'y' => 9, 's' => 11, 'r' => -12, 'd' => 11, 'blur' => 1.6, 'op' => 0.8], ['src' => 'uploads/brand-banners/lily.webp', 'iw' => 400, 'ih' => 300, 'x' => 27, 'y' => 64, 's' => 18, 'r' => -6, 'd' => 12, 'blur' => 0.0, 'op' => 1.0]]],
            ['slug' => 'axis-y-dark-spot-correcting-glow-serum', 'word' => 'SPOTLESS', 'title' => 'Dark Spot Correcting Glow Serum', 'title_ar' => 'سيروم التوهج لتصحيح البقع الداكنة', 'description' => '5% niacinamide with papaya extract and squalane fades the look of dark spots and evens tone, for a brighter, glowing complexion that stays hydrated all day.', 'description_ar' => '5% نياسيناميد مع خلاصة البابايا والسكوالان تخفف مظهر البقع الداكنة وتوحّد اللون، لبشرة أكثر إشراقًا وتوهجًا تبقى مرطبة طوال اليوم.', 'side' => 'Even tone, real glow.', 'side_ar' => 'لون موحّد وتوهج حقيقي.', 'tags' => ['5% Niacinamide', 'Papaya Extract', 'Squalane'], 'tags_ar' => ['5% نياسيناميد', 'خلاصة البابايا', 'سكوالان'], 'colors' => ['#e0f0e3', '#c5e3cc', '#163d22', '#22803f', '#f4fbf5', '#acd8b7'], 'image' => 'p-axisy-serum.webp', 'small' => false, 'image_w' => 249, 'image_h' => 821, 'elements' => [['src' => 'uploads/brand-banners/leaf.webp', 'iw' => 338, 'ih' => 400, 'x' => 58, 'y' => 24, 's' => 22, 'r' => 8, 'd' => 12, 'blur' => 0.0, 'op' => 1.0], ['src' => 'uploads/brand-banners/ice.webp', 'iw' => 400, 'ih' => 357, 'x' => 30, 'y' => 66, 's' => 12, 'r' => -10, 'd' => 9, 'blur' => 1.2, 'op' => 0.85], ['src' => 'uploads/brand-banners/lime.webp', 'iw' => 255, 'ih' => 128, 'x' => 62, 'y' => 70, 's' => 14, 'r' => 10, 'd' => 10, 'blur' => 0.0, 'op' => 1.0], ['src' => 'uploads/brand-banners/ice.webp', 'iw' => 400, 'ih' => 357, 'x' => 28, 'y' => 8, 's' => 10, 'r' => 14, 'd' => 11, 'blur' => 2.0, 'op' => 0.75]]],
        ];
    }

    public function up(): void
    {
        if (! Schema::hasTable('brand_banners')) {
            return;
        }

        $rows = $this->rows();
        $this->ship(array_map(fn ($r) => $r['image'], $rows));

        $ids = DB::table('products')->whereIn('slug', array_column($rows, 'slug'))->pluck('id', 'slug')->all();
        $have = DB::table('brand_banners')->whereIn('product_id', array_values($ids) ?: [0])->pluck('product_id')->all();
        $pos = (int) DB::table('brand_banners')->max('position');
        $now = now();
        $insert = [];

        foreach ($rows as $r) {
            $pid = $ids[$r['slug']] ?? null;

            if ($pid === null || in_array($pid, $have, false)) {
                continue;
            }

            $insert[] = [
                'product_id' => $pid,
                'word' => $r['word'],
                'title' => $r['title'],
                'title_ar' => $r['title_ar'],
                'side' => $r['side'],
                'side_ar' => $r['side_ar'],
                'description' => $r['description'],
                'description_ar' => $r['description_ar'],
                'tags' => json_encode($r['tags'], JSON_UNESCAPED_UNICODE),
                'tags_ar' => json_encode($r['tags_ar'], JSON_UNESCAPED_UNICODE),
                'button_url' => null,
                'colors' => json_encode($r['colors']),
                'image' => 'uploads/brand-banners/'.$r['image'],
                'image_w' => $r['image_w'],
                'image_h' => $r['image_h'],
                'small' => $r['small'],
                'elements' => json_encode($r['elements']),
                'active' => true,
                'position' => ++$pos,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($insert !== []) {
            DB::table('brand_banners')->insert($insert);
        }
    }

    public function down(): void {}

    /** @param list<string> $files */
    private function ship(array $files): void
    {
        foreach ($files as $file) {
            try {
                $src = resource_path('brand-banners/'.$file);
                $rel = 'uploads/brand-banners/'.$file;
                $dest = rtrim(public_path(), '/').'/'.$rel;
                $dir = dirname($dest);

                if (! is_file($src) || (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir))) {
                    continue;
                }

                $tmp = $dest.'.'.getmypid().'.part';

                if (! @copy($src, $tmp) || ! @rename($tmp, $dest)) {
                    @unlink($tmp);

                    continue;
                }

                @chmod($dest, 0644);

                if (class_exists(\App\Support\MediaRegistrar::class)) {
                    \App\Support\MediaRegistrar::record($rel, $file, 'image/webp');
                }

                if (\App\Support\ImageVariants::available()) {
                    \App\Support\ImageVariants::generate('/'.$rel);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
};
