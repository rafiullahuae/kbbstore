<?php

declare(strict_types=1);

use App\Services\Translation\DeliveryTimelineStrings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * 2.60.730: "SHIPPED WITH QUIQUP" IN ARABIC. The shipped email's Quiqup box
 * and button, and the "Shipped by Quiqup . Track now" strip on Track my
 * order, published so /ar and Arabic emails read Arabic the day the package
 * lands. Same words as InterfaceStrings / ArabicInterfaceDrafts /
 * DeliveryTimelineStrings (QuiqupTrackingEmailTest holds them together).
 *
 * ONLY MISSING OR UNCHANGED ROWS. A key with no Arabic row is inserted
 * (published, manual, with the English source's sha1 -- the shape the
 * translation screens write). A row that exists but was never published (an
 * unreviewed draft) is replaced with this wording. A PUBLISHED row -- the
 * owner's own words, or an earlier run of this -- is left exactly as it is.
 * Safe to run again. The translation caches are forgotten afterwards.
 */
return new class extends Migration
{
    /** @return array<string, array{0: string, 1: string}> field => [English, Arabic] */
    public static function rows(): array
    {
        $rows = [];
        foreach (['delivery.by_quiqup', 'delivery.qq_order', 'delivery.track_now'] as $k) {
            $rows['store.' . $k] = DeliveryTimelineStrings::ROWS[$k];
        }
        $ar = \App\Services\Translation\ArabicInterfaceDrafts::all();
        foreach (['quiqup_shipped', 'quiqup_order', 'quiqup_where', 'quiqup_button', 'quiqup_note'] as $k) {
            $rows['email.order_status.' . $k] = [(string) \App\Services\Translation\InterfaceStrings::english('email.order_status.' . $k), (string) ($ar['email.order_status.' . $k] ?? '')];
        }

        return array_filter($rows, fn ($r) => $r[0] !== '' && $r[1] !== '');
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
