<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * "IN THIS ARTICLE" IN ARABIC (Lane TOC, the owner 29 Dec 2026: "bring it back
 * for every blog"). The label of the article page's new contents panel and its
 * phone box, published so /ar/blog/<slug>/ reads Arabic the day the package
 * lands. Same shape and the same rules as 2028_03_19_140000_quiqup_tracking_arabic:
 * a missing row is inserted published, an unreviewed draft is replaced, a
 * PUBLISHED row (the owner's own words) is left exactly as it is. Safe to run
 * again; the translation caches are forgotten afterwards.
 */
return new class extends Migration
{
    /**
     * field => [English, Arabic]. Written out here, not read from InterfaceStrings /
     * ArabicInterfaceDrafts, for the reason 2028_03_19_140000_quiqup_tracking_arabic
     * gives: Core Updates runs this in a process that loaded those classes in their
     * OLD form. ArticleContentsPanelTest holds these words equal to the classes.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function rows(): array
    {
        return [
            'store.journal.contents' => ['In this article', 'في هذه المقالة'],
        ];
    }

    public function up(): void
    {
        if (! Schema::hasTable('translations')) {
            return;
        }

        $rows = self::rows();

        $have = DB::table('translations')->where('locale', 'ar')->where('group', 'ui')->where('item_id', 0)
            ->whereIn('field', array_keys($rows))->get(['id', 'field', 'status'])->keyBy('field');
        $now = now();
        $insert = [];

        foreach ($rows as $field => [$english, $arabic]) {
            $row = $have->get($field);

            if ($row === null) {
                $insert[] = [
                    'locale' => 'ar', 'group' => 'ui', 'item_id' => 0, 'field' => $field, 'value' => $arabic,
                    'status' => 'published', 'source' => 'manual', 'source_hash' => sha1($english),
                    'reviewed_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                ];
            } elseif ($row->status !== 'published') {
                DB::table('translations')->where('id', $row->id)->update([
                    'value' => $arabic, 'status' => 'published', 'source' => 'manual', 'source_hash' => sha1($english),
                    'reviewed_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        foreach (array_chunk($insert, 50) as $chunk) {
            DB::table('translations')->insert($chunk);
        }

        try {
            foreach (['kbb.translations.ar', 'kbb.translations.en'] as $key) {
                Cache::forget($key);
            }
        } catch (\Throwable) {
            // A cache that cannot forget expires on its own.
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('translations')) {
            return;
        }

        foreach (self::rows() as $key => [, $arabic]) {
            DB::table('translations')->where('locale', 'ar')->where('group', 'ui')->where('item_id', 0)
                ->where('field', $key)->where('value', $arabic)->delete();
        }
    }
};
