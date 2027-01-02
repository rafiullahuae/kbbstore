<?php

declare(strict_types=1);

use App\Models\Translation;
use App\Services\Translation\InterfaceStrings;
use App\Services\Translation\TranslationStore;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The owner, 2 January 2027: "replace the journal in footer to Blog / Kbeauty
 * Tips". The English is the code default (InterfaceStrings); the Arabic
 * footer link is a row in `translations`. It follows only while it still
 * holds the word this shop shipped ('المدونة') -- a string the owner typed
 * himself is his and is left alone. Its status stays what it was.
 */
return new class extends Migration
{
    private const FIELD = 'store.footer.link_journal';

    private const OLD = ['المدونة', 'المدوّنة'];

    private const NEW = 'المدونة / نصائح الجمال الكوري';

    public function up(): void
    {
        if (! Schema::hasTable('translations')) {
            return;
        }

        $english = InterfaceStrings::english(TranslationStore::normaliseKey(self::FIELD));

        DB::table('translations')
            ->where('locale', 'ar')
            ->where('group', Translation::GROUP_UI)
            ->where('item_id', 0)
            ->where('field', TranslationStore::normaliseKey(self::FIELD))
            ->whereIn('value', self::OLD)
            ->update([
                'value' => self::NEW,
                'source_hash' => $english === null ? null : sha1($english),
                'updated_at' => now(),
            ]);

        try {
            TranslationStore::flush();
        } catch (\Throwable) {
            // A stale map shows the old word until the next flush; never fail the update over it.
        }
    }

    public function down(): void
    {
        // The owner asked for the new wording; nothing to put back.
    }
};
