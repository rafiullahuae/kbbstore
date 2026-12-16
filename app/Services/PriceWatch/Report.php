<?php

declare(strict_types=1);

namespace App\Services\PriceWatch;

use App\Http\Controllers\OwnerApp\OrdersController;
use App\Support\Url;
use Illuminate\Support\Facades\DB;

/**
 * One answer for every screen that shows Prices Updates -- the admin list, its Overview, the dashboard card, the
 * owner app and the email -- so a price, a change or a margin cannot read differently in two places.
 *
 * FLAT COST. About ten statements whatever the catalogue holds: products, their categories, links, the latest and
 * the previous observation per product and site (two grouped statements), those rows, the checks, the scope. No
 * statement per product (PricesUpdatesTest pins 3 products vs 40).
 *
 * CHANGES are the latest observation against the one before it, for the same product on the same site:
 *   gone    was buyable there (found, an accepted seller, in stock) and is not now
 *   up      the price went up       down    the price went down
 *   back    was not buyable, is now seller  the seller's name changed
 * A row that could not be read (error) is "could not check", never a change.
 */
final class Report
{
    public const SEVERITY = ['gone' => 0, 'up' => 1, 'seller' => 2, 'back' => 3, 'down' => 4];

    /**
     * @param  list<int>|null  $only  limit to these products (the email of a limited run, tests)
     * @return array<string, mixed>
     */
    public static function build(?array $only = null): array
    {
        $scopeIds = Scope::ids();
        $sub = Scope::productQuery($scopeIds);
        if ($only !== null) {
            $sub->whereIn('products.id', $only === [] ? [0] : $only);
        }

        $rows = DB::table('products')->leftJoin('brands', 'brands.id', '=', 'products.brand_id')
            ->whereIn('products.id', $sub)
            ->orderBy('brands.name')->orderBy('products.name')
            ->get(['products.id', 'products.name', 'products.slug', 'products.price', 'products.sale_price', 'products.stock_status',
                'products.type', 'products.image', 'products.brand_id', 'products.category_id', 'brands.name as brand']);

        $cats = [];
        if ($scopeIds['category'] !== []) {
            foreach (DB::table('category_product')->whereIn('product_id', clone $sub)->whereIn('category_id', $scopeIds['category'])->get(['product_id', 'category_id']) as $c) {
                $cats[(int) $c->product_id][(int) $c->category_id] = true;
            }
        }

        $links = [];
        foreach (DB::table('price_watch_links')->whereIn('product_id', clone $sub)->get(['product_id', 'platform', 'url', 'confirmed', 'title', 'learned']) as $l) {
            $links[(int) $l->product_id][(string) $l->platform] = ['url' => Scanners::safeLink((string) $l->platform, (string) $l->url), 'confirmed' => (bool) $l->confirmed,
                'learned' => (bool) $l->learned,
                'title' => $l->title === null ? null : mb_substr((string) $l->title, 0, 200)];
        }

        $obs = self::observations($sub);

        $products = [];
        foreach ($rows as $r) {
            $pid = (int) $r->id;
            $sell = self::selling($r->price, $r->sale_price);
            $plats = [];
            $changes = [];
            $best = null;
            $seenNow = false;
            $seenPrev = false;
            foreach (Platforms::keys() as $k) {
                $now = $obs[$pid][$k]['now'] ?? null;
                $prev = $obs[$pid][$k]['prev'] ?? null;
                $seenNow = $seenNow || $now !== null;
                $seenPrev = $seenPrev || $prev !== null;
                $link = $links[$pid][$k] ?? null;
                $cell = self::cell($k, $now, $prev, $link);
                $plats[$k] = $cell;
                // Only a page a person confirmed is news. An unconfirmed suggestion said "was not available" about a face
                // mask the shop never sold (15 Dec 2026); it stays on its row, out of the changes and the email.
                foreach (($link['confirmed'] ?? false) === true ? self::changes($k, $now, $prev) : [] as $c) {
                    $changes[] = $c;
                }
                if ($cell['buyable'] && ($best === null || $cell['price'] < $best['price'])) {
                    $best = ['platform' => $k, 'price' => $cell['price'], 'seller' => $cell['seller'], 'prev' => $cell['prev_price'], 'prev_buyable' => $cell['prev_buyable']];
                }
            }
            usort($changes, fn ($a, $b) => self::SEVERITY[$a['type']] <=> self::SEVERITY[$b['type']]);
            $catIds = array_keys($cats[$pid] ?? []);
            if ($r->category_id !== null && in_array((int) $r->category_id, $scopeIds['category'], true)) {
                $catIds[] = (int) $r->category_id;
            }
            $products[] = [
                'id' => $pid,
                'name' => (string) $r->name,
                'brand' => (string) ($r->brand ?? ''),
                'brand_id' => $r->brand_id === null ? null : (int) $r->brand_id,
                'category_ids' => array_values(array_unique($catIds)),
                'url' => Url::to('/product/'.$r->slug.'/'),
                'thumb' => $r->image ? OrdersController::thumb((string) $r->image) : null,
                'variable' => $r->type === 'variable',
                'price' => $r->price === null ? null : (int) $r->price,
                'sale_price' => $r->sale_price === null ? null : (int) $r->sale_price,
                'selling' => $sell,
                'stock_status' => (string) $r->stock_status,
                'platforms' => $plats,
                'best' => $best,
                'margin' => $best !== null && $sell !== null ? $sell - $best['price'] : null,
                'margin_pct' => $best !== null && $sell ? round(($sell - $best['price']) / $sell * 100, 1) : null,
                'changes' => $changes,
                // read this time and absent from every site in the report before: the row's "New" tag (16 Dec 2026)
                'is_new' => $seenNow && ! $seenPrev,
            ];
        }

        return [
            'products' => $products,
            'platforms' => array_map(fn ($k) => ['key' => $k, 'label' => Platforms::ALL[$k]['label'], 'short' => Platforms::ALL[$k]['short'], 'mode' => Platforms::ALL[$k]['mode'],
                'rule' => Platforms::ALL[$k]['sellers'] === null ? 'They are the only seller.' : 'Only "Sold by '.implode('" / "', array_map('ucfirst', Platforms::ALL[$k]['sellers'])).'" counts.'], Platforms::keys()),
            'scope' => Scope::named($scopeIds),
            'learning' => Learning::summary(),
            'checks' => self::checks(),
        ];
    }

    /** @return array<int, array<string, array{now: ?object, prev: ?object}>> */
    public static function observations($productSub): array
    {
        $latest = DB::table('price_watch_observations')->whereIn('product_id', clone $productSub)
            ->groupBy('product_id', 'platform')->selectRaw('product_id, platform, MAX(check_id) as c');
        $prev = DB::table('price_watch_observations as o')
            ->joinSub(clone $latest, 'l', fn ($j) => $j->on('l.product_id', '=', 'o.product_id')->on('l.platform', '=', 'o.platform')->on('o.check_id', '<', 'l.c'))
            ->groupBy('o.product_id', 'o.platform')->selectRaw('o.product_id, o.platform, MAX(o.check_id) as c')->get();
        $latest = $latest->get();

        $want = [];
        $checkIds = [];
        foreach ([['now', $latest], ['prev', $prev]] as [$slot, $set]) {
            foreach ($set as $r) {
                $want[(int) $r->product_id.'|'.$r->platform.'|'.(int) $r->c] = $slot;
                $checkIds[(int) $r->c] = true;
            }
        }
        $out = [];
        if ($checkIds === []) {
            return $out;
        }
        $rows = DB::table('price_watch_observations')->whereIn('product_id', clone $productSub)->whereIn('check_id', array_keys($checkIds))
            ->get(['check_id', 'product_id', 'platform', 'found', 'in_stock', 'price_fils', 'was_fils', 'seller', 'eligible', 'url', 'error', 'observed_at']);
        foreach ($rows as $r) {
            $slot = $want[(int) $r->product_id.'|'.$r->platform.'|'.(int) $r->check_id] ?? null;
            if ($slot !== null) {
                $out[(int) $r->product_id][(string) $r->platform][$slot] = $r;
            }
        }

        return $out;
    }

    /** Buyable: found, an accepted seller (re-decided from the stored name), in stock, a price. */
    public static function buyable(string $platform, ?object $o): bool
    {
        return $o !== null && $o->error === null && (bool) $o->found && (bool) $o->in_stock && $o->price_fils !== null
            && Platforms::eligible($platform, $o->seller);
    }

    /** @return list<array{type: string, platform: string, from: ?int, to: ?int, seller: ?string, prev_seller?: ?string}> */
    public static function changes(string $platform, ?object $now, ?object $prev): array
    {
        if ($now === null || $prev === null || $now->error !== null || $prev->error !== null) {
            return [];
        }
        if (($now->url ?? null) !== null && ($prev->url ?? null) !== null && $now->url !== $prev->url) {
            return []; // the link was changed between the two reports: two different pages, not a change in one
        }
        $was = self::buyable($platform, $prev);
        $is = self::buyable($platform, $now);
        $base = ['platform' => $platform, 'from' => $was ? (int) $prev->price_fils : null, 'to' => $is ? (int) $now->price_fils : null,
            'seller' => Platforms::sellerLabel($platform, $now->seller ?? $prev->seller)];
        $out = [];
        if (! $was && $is) {
            $out[] = ['type' => 'back', 'detail' => $prev->found ? 'in_stock' : 'listed'] + $base;
        } elseif ($was && ! $is) {
            $out[] = ['type' => 'gone', 'detail' => ! $now->found ? 'unlisted' : (! Platforms::eligible($platform, $now->seller) ? 'seller' : 'out_of_stock')] + $base;
        } elseif ($was && $is && (int) $prev->price_fils !== (int) $now->price_fils) {
            $out[] = ['type' => (int) $now->price_fils > (int) $prev->price_fils ? 'up' : 'down'] + $base;
        }
        $ps = Platforms::sellerLabel($platform, $prev->seller);
        $ns = Platforms::sellerLabel($platform, $now->seller);
        if ($ps !== null && $ns !== null && strcasecmp($ps, $ns) !== 0 && Platforms::ALL[$platform]['self'] === null) {
            $out[] = ['type' => 'seller', 'prev_seller' => $ps] + $base;
        }

        return $out;
    }

    private static function cell(string $k, ?object $now, ?object $prev, ?array $link): array
    {
        $confirmed = $link === null ? null : $link['confirmed'];
        $buy = self::buyable($k, $now) && $confirmed === true;

        return [
            'state' => $now === null ? ($link === null ? 'none' : 'pending') : ($now->error !== null ? 'error' : ($now->found ? 'found' : 'unlisted')),
            'link' => $link['url'] ?? ($now !== null ? Scanners::safeLink($k, $now->url) : null),
            'confirmed' => $confirmed,
            'learned' => (bool) ($link['learned'] ?? false),
            'match' => $confirmed === false || ($link['learned'] ?? false) ? ($link['title'] ?? null) : null,
            'price' => $now !== null && $now->price_fils !== null ? (int) $now->price_fils : null,
            'was' => $now !== null && $now->was_fils !== null ? (int) $now->was_fils : null,
            'in_stock' => $now?->in_stock === null ? null : (bool) $now->in_stock,
            'seller' => $now !== null ? Platforms::sellerLabel($k, $now->seller) : null,
            'eligible' => $now !== null && Platforms::eligible($k, $now->seller),
            'buyable' => $buy,
            'error' => $now?->error,
            'checked_at' => $now?->observed_at,
            'prev_state' => $prev === null ? null : ($prev->error !== null ? 'error' : ($prev->found ? 'found' : 'unlisted')),
            'prev_price' => $prev !== null && $prev->price_fils !== null ? (int) $prev->price_fils : null,
            'prev_in_stock' => $prev?->in_stock === null ? null : (bool) $prev->in_stock,
            'prev_buyable' => self::buyable($k, $prev),
            'prev_seller' => $prev !== null ? Platforms::sellerLabel($k, $prev->seller) : null,
            'prev_at' => $prev?->observed_at,
        ];
    }

    public static function selling(mixed $price, mixed $sale): ?int
    {
        if ($price === null) {
            return null;
        }
        $p = (int) $price;

        return $sale !== null && (int) $sale > 0 && (int) $sale < $p ? (int) $sale : $p;
    }

    /** @return array<string, mixed> the last finished check, the run in progress, the last one from the Mac */
    public static function checks(): array
    {
        $cols = ['id', 'trigger', 'status', 'total', 'processed', 'current_platform', 'found', 'changes', 'error', 'started_at', 'heartbeat_at', 'finished_at', 'created_at'];
        $last = DB::table('price_watch_checks')->where('status', 'done')->where('trigger', '!=', 'runner')->orderByDesc('id')->first($cols);
        $active = CheckRunner::active();
        $runner = DB::table('price_watch_checks')->where('trigger', 'runner')->orderByDesc('id')->first($cols);
        $failed = DB::table('price_watch_checks')->where('status', 'failed')->where('trigger', '!=', 'runner')->where('id', '>', $last->id ?? 0)->orderByDesc('id')->first($cols);
        $prev = $last ? DB::table('price_watch_checks')->where('status', 'done')->where('id', '<', $last->id)->orderByDesc('id')->value('finished_at') : null;

        return [
            'last' => $last ? CheckRunner::publicRow($last) : null,
            'previous_at' => $prev,
            'active' => $active ? CheckRunner::publicRow($active) : null,
            'runner' => $runner ? CheckRunner::publicRow($runner) : null,
            'mac' => CheckRunner::macState(),
            'last_failed' => $failed ? CheckRunner::publicRow($failed) : null,
            'next_at' => CheckRunner::nextScheduled()?->toIso8601String(),
        ];
    }
}
