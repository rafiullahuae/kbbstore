<?php

declare(strict_types=1);

use App\Services\PriceWatch\Matcher;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * (15 Dec 2026) Suggested matches are decided by Matcher: brand, kind of product, size, variant and words must all
 * agree. "Abib - Collagen Eye Patch Jericho Rose Jelly" had been suggested Chemist Warehouse's "Face Mask Collagen
 * Gel Jericho Rose Jelly 35ml".
 *
 *   price_watch_links.title    the page's own title, shown under "Suggested match" so it can be judged at a glance
 *   price_watch_rejects        a page the owner called "Wrong match" for a product; never suggested for it again
 *
 * Then every UNCONFIRMED link already stored is judged again. The page's title is read back from its own address
 * (Chemist Warehouse handle, Aster and Noon slug); one Matcher refuses is removed together with what was read from
 * it, so its price stops showing. An Amazon address carries no name and a confirmed link is a person's decision:
 * both are left alone. The next check suggests again under the new rule.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('price_watch_links') && ! Schema::hasColumn('price_watch_links', 'title')) {
            Schema::table('price_watch_links', function (Blueprint $t) {
                $t->string('title', 200)->nullable()->after('external_id');
            });
        }
        if (! Schema::hasTable('price_watch_rejects')) {
            Schema::create('price_watch_rejects', function (Blueprint $t) {
                $t->id();
                $t->foreignId('product_id')->constrained()->cascadeOnDelete();
                $t->string('platform', 16);
                $t->string('external_id', 191);
                $t->timestamp('created_at')->nullable();
                $t->unique(['product_id', 'platform', 'external_id']);
            });
        }
        if (! Schema::hasTable('price_watch_links')) {
            return;
        }

        $removed = 0;
        $links = DB::table('price_watch_links as l')->join('products as p', 'p.id', '=', 'l.product_id')
            ->leftJoin('brands as b', 'b.id', '=', 'p.brand_id')->where('l.confirmed', false)
            ->get(['l.id', 'l.product_id', 'l.platform', 'l.url', 'p.name', 'p.description', 'p.short_description', 'b.name as brand']);
        foreach ($links as $l) {
            $title = self::titleFromUrl((string) $l->platform, (string) $l->url, (string) $l->brand);
            if ($title === null) {
                continue;
            }
            $ours = Matcher::product((string) $l->brand, (string) $l->name, trim((string) $l->description.' '.(string) $l->short_description));
            if (Matcher::score((string) $l->brand, $ours, $title) !== null) {
                DB::table('price_watch_links')->where('id', $l->id)->update(['title' => mb_substr($title, 0, 200)]);

                continue;
            }
            DB::table('price_watch_observations')->where('product_id', $l->product_id)->where('platform', $l->platform)->where('url', $l->url)->delete();
            DB::table('price_watch_links')->where('id', $l->id)->delete();
            $removed++;
        }

        if (app()->runningInConsole()) {
            echo "Prices Updates: {$removed} suggested match(es) that were not the same product removed.\n";
        }
    }

    /** "abib-face-mask-collagen-gel-jericho-rose-jelly-35ml" -> "abib face mask collagen gel jericho rose jelly 35ml". */
    private static function titleFromUrl(string $platform, string $url, string $brand): ?string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $m = [];
        $slug = match ($platform) {
            'cw' => preg_match('#^/products/([a-z0-9-]{1,200})/?$#', $path, $m) ? $m[1] : null,
            'aster' => preg_match('#/p/([a-z0-9-]{1,200})/\d{3,12}/?$#', $path, $m) ? $m[1] : null,
            'noon' => preg_match('#^/uae-en/([a-z0-9-]{1,200})/[A-Z0-9]{6,30}/p/?$#', $path, $m) ? $m[1] : null,
            default => null,
        };
        if ($slug === null) {
            return null;
        }
        $title = str_replace('-', ' ', $slug);
        $squash = fn (string $s) => preg_replace('/[^a-z0-9]/', '', strtolower($s)) ?? '';

        // Aster and Noon slugs do not always begin with the brand; the brand check is the supplier's listing, not the slug
        return str_starts_with($squash($title), $squash($brand)) ? $title : $brand.' '.$title;
    }

    public function down(): void {}
};
