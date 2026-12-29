<?php
/*
 * Seed the Lane TOC preview: the demo catalogue (db:seed) plus Journal articles.
 * `long-article` carries seven h2 sections the way the live Journal's posts do,
 * ending with the SEO Desk's "Shop the products" and "Frequently asked
 * questions" (one h3 per question), and its Arabic is published so /ar shows
 * the RTL panel. `short-article` has two h2s: no panel. Preview database only.
 */
use App\Models\Post;
use Illuminate\Support\Facades\DB;

$para = '<p>Korean skincare works best when each step has a job. In UAE heat a light, layered routine beats a heavy one, '
    . 'and sunscreen is the step that does the most for how skin looks in five years. Keep it simple, keep it daily.</p>';
$sections = ['Why your routine stops working', 'Double cleansing, done right', 'Toners and essences: what each one does',
    'Serums for heat and humidity', 'Sunscreen you will actually reapply'];
$body = $para;
foreach ($sections as $s) {
    $body .= '<h2>' . e($s) . '</h2>' . $para . $para;
}
$body .= '<h2>Shop the products</h2>[kbb_products limit="4" columns="4"]';
$body .= '<h2>Frequently asked questions</h2>';
foreach (['Can I skip toner?', 'How much sunscreen is enough?', 'Is double cleansing for oily skin only?'] as $q) {
    $body .= '<h3>' . e($q) . '</h3><p>Short answer first, then the reason, in two sentences a reader can act on.</p>';
}

$ar = '<p>تعمل العناية الكورية بالبشرة بأفضل شكل عندما يكون لكل خطوة دورها. في حرارة الإمارات، الروتين الخفيف أفضل من الثقيل، والواقي الشمسي هو الخطوة الأهم.</p>';
$arSections = ['لماذا يتوقف روتينكِ عن العمل', 'التنظيف المزدوج بالطريقة الصحيحة', 'التونر والإيسنس: ما وظيفة كل منهما',
    'السيروم للحرارة والرطوبة', 'واقي شمس ستعيدين وضعه فعلًا'];
$arBody = $ar;
foreach ($arSections as $s) {
    $arBody .= '<h2>' . e($s) . '</h2>' . $ar . $ar;
}
$arBody .= '<h2>تسوّقي المنتجات</h2>[kbb_products limit="4" columns="4"]<h2>الأسئلة الشائعة</h2><h3>هل يمكنني تخطي التونر؟</h3><p>إجابة قصيرة أولًا ثم السبب.</p>';

// An owner for the admin shot of the switch (Content -> Blog Posts).
\App\Models\AdminUser::updateOrCreate(['email' => 'owner@preview.test'], [
    'name' => 'Preview Owner', 'password' => 'preview-secret-1', 'role' => 'owner',
]);

$long = Post::query()->updateOrCreate(['slug' => 'long-article'], [
    'title' => 'The UAE-heat Korean routine, step by step', 'excerpt' => 'Seven sections, one routine.',
    'body' => $body, 'tag' => 'Routine', 'author' => 'K-Beauty Bliss', 'status' => 'published', 'published_at' => now()->subDay(),
]);
Post::query()->updateOrCreate(['slug' => 'short-article'], [
    'title' => 'Two quick notes on SPF', 'excerpt' => 'Two sections.',
    'body' => '<p>Intro.</p><h2>One</h2><p>a</p><h2>Two</h2><p>b</p>', 'tag' => 'SPF', 'author' => 'K-Beauty Bliss',
    'status' => 'published', 'published_at' => now()->subDays(2),
]);
foreach (['title' => 'روتين كوري لحرارة الإمارات، خطوة بخطوة', 'body' => $arBody, 'excerpt' => 'سبعة أقسام، روتين واحد.'] as $f => $v) {
    DB::table('translations')->updateOrInsert(
        ['locale' => 'ar', 'group' => 'posts', 'item_id' => $long->id, 'field' => $f],
        ['value' => $v, 'status' => 'published', 'source' => 'manual', 'source_hash' => sha1((string) $long->{$f}),
         'reviewed_at' => now(), 'created_at' => now(), 'updated_at' => now()]
    );
}
// /ar on and right-to-left, as the live shop has it; the interface drafts approved.
$sv = app(\App\Services\SettingsService::class);
$sv->set(\App\Support\Locale::SETTING_ENABLED, true);
$sv->set(\App\Support\Locale::SETTING_RTL, true);
if (is_file(__DIR__.'/ar-publish-drafts.php')) {
    require __DIR__.'/ar-publish-drafts.php';
}
$sv->flush();
\App\Models\Setting::flushMap();
\App\Services\SettingsService::forgetMemo();
\App\Services\Translation\TranslationStore::flush();
echo "toc seed: " . Post::count() . " posts\n";
