<?php

declare(strict_types=1);

namespace App\Services\PriceWatch;

use App\Http\Controllers\Admin\ProductEditorApiController;
use App\Models\AdminUser;
use App\Support\EditPresence;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\InputBag;

/**
 * Single and bulk price actions from Prices Updates. EVERY write goes through ProductEditorApiController::save(),
 * the admin product editor's own path, so the same rules refuse the same things (whole dirhams on a change, a sale
 * above the regular price, a product open in someone else's editor) and the same caches, feeds and logs follow.
 *
 * Bounded: at most MAX_ROWS products, a percentage within (0, 90], an amount within (0, 5,000] AED, no price may
 * reach zero. Variable products are skipped for price changes (their prices live on each option). Every change is
 * logged in price_change_log under one batch id; undo() puts back only the products whose values are still what
 * this batch wrote, so a later edit by a person is never overwritten.
 */
final class PriceActions
{
    public const MAX_ROWS = 500;

    public const MAX_PCT = 90;

    public const MAX_AED = 5000;

    /** 'set' is the manual edit (the default on both screens, 16 Dec 2026): the owner types each product's regular and
     *  sale price himself. increase / decrease are the formula, kept as the second choice. */
    public const OPS = ['set', 'increase', 'decrease', 'out_of_stock', 'in_stock'];

    /**
     * @param  array<string, mixed>  $in  op, mode (pct|aed), value, target (selling|both), rounding (whole|nine), ids
     * @return array{ok: bool, message: string, batch?: string, done?: int, skipped?: list<array{id: int, name: string, why: string}>}
     */
    public static function apply(array $in, ?AdminUser $admin, string $source = 'admin'): array
    {
        $op = (string) ($in['op'] ?? '');
        $mode = (string) ($in['mode'] ?? 'pct');
        $target = (string) ($in['target'] ?? 'selling');
        $rounding = (string) ($in['rounding'] ?? 'whole');
        $ids = is_array($in['ids'] ?? null) ? array_values(array_unique(array_filter(array_map(fn ($v) => is_numeric($v) ? (int) $v : 0, $in['ids'])))) : [];
        $value = is_numeric($in['value'] ?? null) ? (float) $in['value'] : 0.0;
        $typed = is_array($in['prices'] ?? null) ? $in['prices'] : [];

        if (! in_array($op, self::OPS, true) || ! in_array($mode, ['pct', 'aed'], true) || ! in_array($target, ['selling', 'both'], true)
            || ! in_array($rounding, ['whole', 'nine'], true)) {
            return ['ok' => false, 'message' => 'That action is not one this screen offers.'];
        }
        if ($ids === []) {
            return ['ok' => false, 'message' => 'Select at least one product.'];
        }
        if (count($ids) > self::MAX_ROWS) {
            return ['ok' => false, 'message' => 'At most '.self::MAX_ROWS.' products at a time.'];
        }
        $priced = in_array($op, ['increase', 'decrease'], true);
        if ($priced && ($value <= 0 || ($mode === 'pct' && $value > self::MAX_PCT) || ($mode === 'aed' && $value > self::MAX_AED))) {
            return ['ok' => false, 'message' => $mode === 'pct' ? 'Enter a percentage between 0 and '.self::MAX_PCT.'.' : 'Enter an amount between 0 and '.self::MAX_AED.' AED.'];
        }
        // Only products being watched: this screen cannot reach the rest of the catalogue.
        $watched = array_flip(Scope::productIds());
        $products = DB::table('products')->whereIn('id', $ids)->get(['id', 'name', 'type', 'price', 'sale_price', 'stock_status'])->keyBy('id');

        $batch = (string) Str::uuid();
        $done = 0;
        $skipped = [];
        foreach ($ids as $id) {
            $p = $products[$id] ?? null;
            if ($p === null || ! isset($watched[$id])) {
                $skipped[] = ['id' => $id, 'name' => (string) ($p->name ?? '#'.$id), 'why' => 'Not in the products being checked.'];

                continue;
            }
            $before = self::snapshot($p);
            if ($op === 'set') {
                $post = $p->type === 'variable' ? 'Has options: change each option\'s price in the product editor.' : self::typed($p, $typed[$id] ?? $typed[(string) $id] ?? null);
                if (is_string($post)) {
                    $skipped[] = ['id' => $id, 'name' => (string) $p->name, 'why' => $post];

                    continue;
                }
                if ($post === []) {
                    continue;   // typed exactly what it already was: nothing to save, nothing to log
                }
            } elseif ($priced) {
                if ($p->type === 'variable') {
                    $skipped[] = ['id' => $id, 'name' => (string) $p->name, 'why' => 'Has options: change each option\'s price in the product editor.'];

                    continue;
                }
                $post = self::newPrices($p, $op, $mode, $value, $target, $rounding);
                if (is_string($post)) {
                    $skipped[] = ['id' => $id, 'name' => (string) $p->name, 'why' => $post];

                    continue;
                }
            } else {
                $post = ['stock_status' => $op === 'out_of_stock' ? 'outofstock' : 'instock'];
            }
            $why = self::save($id, $post, $admin);
            if ($why !== null) {
                $skipped[] = ['id' => $id, 'name' => (string) $p->name, 'why' => $why];

                continue;
            }
            $after = self::snapshot(DB::table('products')->where('id', $id)->first(['price', 'sale_price', 'stock_status']));
            DB::table('price_change_log')->insert(['batch' => $batch, 'admin_user_id' => $admin?->id, 'product_id' => $id,
                'before' => json_encode($before), 'after' => json_encode($after), 'source' => mb_substr($source, 0, 20),
                'summary' => mb_substr(self::summary($op, $mode, $value, $target), 0, 191), 'created_at' => now()]);
            $done++;
        }

        return ['ok' => $done > 0, 'batch' => $done > 0 ? $batch : null, 'done' => $done, 'skipped' => $skipped,
            'message' => $done === 0 ? 'Nothing was changed.' : $done.' product'.($done === 1 ? '' : 's').' updated'.($skipped === [] ? '.' : ', '.count($skipped).' skipped.')];
    }

    /** @return array{ok: bool, message: string, restored: int, kept: int} */
    public static function undo(string $batch, ?AdminUser $admin): array
    {
        if (! Str::isUuid($batch)) {
            return ['ok' => false, 'message' => 'Unknown change.', 'restored' => 0, 'kept' => 0];
        }
        $rows = DB::table('price_change_log')->where('batch', $batch)->whereNull('undone_at')->limit(self::MAX_ROWS)->get();
        if ($rows->isEmpty()) {
            return ['ok' => false, 'message' => 'That change was already undone, or does not exist.', 'restored' => 0, 'kept' => 0];
        }
        $restored = 0;
        $kept = 0;
        foreach ($rows as $r) {
            $now = DB::table('products')->where('id', $r->product_id)->first(['price', 'sale_price', 'stock_status']);
            $after = (array) json_decode((string) $r->after, true);
            $before = (array) json_decode((string) $r->before, true);
            // Somebody changed it since: their change stands.
            if ($now === null || self::snapshot($now) != $after) {
                $kept++;

                continue;
            }
            $post = [];
            foreach (['price' => 'price_aed', 'sale_price' => 'sale_aed'] as $col => $field) {
                if (($before[$col] ?? null) !== ($after[$col] ?? null)) {
                    $post[$field] = self::aed($before[$col] ?? null);
                }
            }
            if (($before['stock_status'] ?? null) !== ($after['stock_status'] ?? null)) {
                $post['stock_status'] = (string) $before['stock_status'];
            }
            if ($post !== [] && self::restore((int) $r->product_id, $post, $before, $admin) !== null) {
                $kept++;

                continue;
            }
            DB::table('price_change_log')->where('id', $r->id)->update(['undone_at' => now()]);
            $restored++;
        }

        return ['ok' => $restored > 0, 'restored' => $restored, 'kept' => $kept,
            'message' => $restored.' product'.($restored === 1 ? '' : 's').' put back'.($kept > 0 ? ', '.$kept.' left as they are (changed since, or refused).' : '.')];
    }

    /** @return array{price: ?int, sale_price: ?int, stock_status: string} */
    private static function snapshot(?object $p): array
    {
        return ['price' => $p?->price === null ? null : (int) $p->price, 'sale_price' => $p?->sale_price === null ? null : (int) $p->sale_price,
            'stock_status' => (string) ($p->stock_status ?? '')];
    }

    /**
     * The manual edit: the regular and sale price exactly as typed, in AED. Only a field that differs from the shop's
     * value is posted, so an untouched imported price in fils is never re-sent. An empty sale removes the sale.
     *
     * @param  mixed  $row  {regular, sale}
     * @return array<string, string>|string
     */
    public static function typed(object $p, mixed $row): array|string
    {
        if (! is_array($row)) {
            return 'No price was entered.';
        }
        $num = '/^\d{1,6}(\.\d{1,2})?$/';
        $reg = trim((string) ($row['regular'] ?? ''));
        $sale = trim((string) ($row['sale'] ?? ''));
        if (! preg_match($num, $reg) || (float) $reg <= 0) {
            return 'Enter the regular price as a number, like 120.';
        }
        if ($sale !== '' && (! preg_match($num, $sale) || (float) $sale <= 0)) {
            return 'Enter the sale price as a number, like 99, or leave it empty for no sale.';
        }
        if ($sale !== '' && (float) $sale >= (float) $reg) {
            return 'The sale price must be below the regular price.';
        }
        $regF = (int) round((float) $reg * 100);
        $saleF = $sale === '' ? null : (int) round((float) $sale * 100);
        $out = [];
        if ($regF !== ($p->price === null ? null : (int) $p->price)) {
            $out['price_aed'] = self::aed($regF);
        }
        $nowSale = $p->sale_price === null || (int) $p->sale_price <= 0 ? null : (int) $p->sale_price;
        if ($saleF !== $nowSale) {
            $out['sale_aed'] = self::aed($saleF);
        } elseif (isset($out['price_aed']) && $saleF !== null) {
            $out['sale_aed'] = self::aed($saleF);   // the editor checks the pair together
        }

        return $out;
    }

    /** The editor fields to post, or a sentence why not. */
    public static function newPrices(object $p, string $op, string $mode, float $value, string $target, string $rounding): array|string
    {
        $price = $p->price === null ? null : (int) $p->price;
        $sale = $p->sale_price === null ? null : (int) $p->sale_price;
        if ($price === null || $price <= 0) {
            return 'Has no regular price.';
        }
        $onSale = $sale !== null && $sale > 0 && $sale < $price;
        $move = function (int $fils) use ($op, $mode, $value, $rounding): ?int {
            $sign = $op === 'increase' ? 1 : -1;
            $raw = $mode === 'pct' ? $fils * (1 + $sign * $value / 100) : $fils + $sign * $value * 100;

            return self::round($raw, $rounding);
        };
        $out = [];
        if ($target === 'both' || ! $onSale) {
            $np = $move($price);
            if ($np === null) {
                return 'The new price would be zero or less.';
            }
            $out['price_aed'] = self::aed($np);
        }
        if ($onSale) {
            if ($target === 'both' || $target === 'selling') {
                $ns = $move($sale);
                if ($ns === null) {
                    return 'The new sale price would be zero or less.';
                }
                $regular = isset($out['price_aed']) ? (int) round((float) $out['price_aed'] * 100) : $price;
                if ($ns >= $regular) {
                    return 'The new sale price would not be below the regular price.';
                }
                $out['sale_aed'] = self::aed($ns);
            }
        }

        return $out;
    }

    /** Whole dirhams (the editor refuses a changed price in fils), or the nearest whole price ending in 9. */
    public static function round(float $fils, string $rounding): ?int
    {
        $aed = $fils / 100;
        if ($rounding === 'nine') {
            $lo = (int) (floor(($aed + 1) / 10) * 10) - 1;
            $hi = $lo + 10;
            $n = ($aed - $lo) <= ($hi - $aed) ? $lo : $hi;
            $n = $n < 9 ? 9 : $n;
        } else {
            $n = (int) round($aed);
        }

        return $n >= 1 && $aed > 0 ? $n * 100 : null;
    }

    private static function aed(?int $fils): string
    {
        return $fils === null ? '' : ($fils % 100 === 0 ? (string) intdiv($fils, 100) : number_format($fils / 100, 2, '.', ''));
    }

    private static function summary(string $op, string $mode, float $value, string $target): string
    {
        return match ($op) {
            'out_of_stock' => 'Marked out of stock',
            'in_stock' => 'Marked in stock',
            'set' => 'Prices typed by hand',
            default => ucfirst($op).' '.($mode === 'pct' ? rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.').'%' : 'AED '.rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.'))
                .($target === 'both' ? ' (regular and sale)' : ' (selling price)'),
        };
    }

    /**
     * Undo's write. The editor's own save, except for a price that was in fils before (imported from WooCommerce):
     * the editor refuses fils only because they would be a NEW value, and putting back the exact earlier value is
     * the whole point of undo, so that one product is written back on the model (the same saved/observer events).
     */
    private static function restore(int $id, array $post, array $before, ?AdminUser $admin): ?string
    {
        $legacy = false;
        foreach (['price', 'sale_price'] as $col) {
            $legacy = $legacy || (($before[$col] ?? null) !== null && $before[$col] % 100 !== 0);
        }
        if (! $legacy) {
            return self::save($id, $post, $admin);
        }
        if ($admin !== null && ($who = EditPresence::heldByOther('product', (string) $id, $admin)) !== null) {
            return $who.' has this product open in the admin.';
        }
        $p = \App\Models\Product::find($id);
        if ($p === null) {
            return 'That product no longer exists.';
        }
        $p->forceFill(['price' => $before['price'] ?? null, 'sale_price' => $before['sale_price'] ?? null]
            + (isset($post['stock_status']) ? \App\Support\StockLevels::fromPosted((string) $post['stock_status']) : []))->save();

        return null;
    }

    /** The admin editor's own save. Null on success, else the editor's sentence. */
    private static function save(int $id, array $input, ?AdminUser $admin): ?string
    {
        if ($admin !== null && ($who = EditPresence::heldByOther('product', (string) $id, $admin)) !== null) {
            return $who.' has this product open in the admin.';
        }
        $sub = Request::create('/admin-api/products/'.$id, 'POST');
        $sub->headers->set('Accept', 'application/json');
        $sub->setJson(new InputBag($input));
        $sub->request = new InputBag($input);
        $sub->setUserResolver(fn () => $admin);
        try {
            $res = app(ProductEditorApiController::class)->save($sub, $id);
        } catch (ValidationException $e) {
            return (string) (collect($e->errors())->flatten()->first() ?? 'Refused by the product editor.');
        }
        if ($res->getStatusCode() !== 200) {
            return (string) (((array) $res->getData(true))['message'] ?? 'Refused by the product editor.');
        }

        return null;
    }
}
