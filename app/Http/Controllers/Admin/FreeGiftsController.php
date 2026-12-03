<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\CartTracking\GiftClicks;
use App\Services\FreeGifts;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Marketing -> Free gifts (Lane FG). Every route is in routes/free-gifts-admin.php,
 * inside the guarded admin-api group; AdminCapabilities maps the GETs to
 * freegifts.view and everything else to freegifts.manage, failing closed.
 *
 * Every write is validated here and nowhere else: amounts are whole dirhams,
 * min below max, bands never overlap, a quantity is 1-50, a product exists, is
 * not deleted, a product with options names one of ITS OWN variations (Lane
 * FGV), and a select stores one of its own options.
 * Every band or gift change recompiles the storefront's copy
 * (FreeGifts::compile()), so the shop never reads the two tables.
 */
class FreeGiftsController extends Controller
{
    public const MAX_RANGES = 20;

    // 60: main gifts and their backups (the owner, 23 October).
    public const MAX_GIFTS = 60;

    /** A gift with this many units or fewer reads "Low" (Overview, Ranges, Gift products). Stated on screen. */
    public const LOW_STOCK = 20;

    /** Overview's numbers look back this many days. */
    public const STATS_DAYS = 30;

    public function __construct(private FreeGifts $gifts) {}

    /** GET /admin-api/free-gifts -- everything the five tabs draw. */
    public function show(): JsonResponse
    {
        return response()->json($this->payload());
    }

    /**
     * POST /admin-api/free-gifts/switch {mode: off|testing|live} -- the Mode.
     *
     * NEVER refused for the checklist (Lane FG3, the owner 22 Oct: "allow me
     * to enable the gifts and test, it should not be restricted by
     * non-available products"). A missing, sold-out or unpublished gift is
     * skipped by the shop and the rest of its range is still given; a range
     * with nothing it can give gives nothing. The Overview highlights them.
     *
     * The one case left is Testing with nobody on the list, which would show
     * nobody. Rather than refuse, the address the request comes from -- the
     * owner at this screen -- is put on the list and the answer says so
     * (`added_ip`), so the screen can toast it. Only when that address is
     * not a usable IP is it refused. The old {on} is still read: true is live.
     */
    public function switch(Request $request): JsonResponse
    {
        $request->validate(['mode' => ['nullable', Rule::in(FreeGifts::MODES)]]);
        $mode = $request->filled('mode') ? (string) $request->input('mode') : ($request->boolean('on') ? 'live' : 'off');

        $config = $this->gifts->freshConfig();
        $added = null;

        if ($mode === 'testing' && $config['testers'] === []) {
            $ip = (string) ($request->ip() ?? '');

            if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                return response()->json(['error' => 'Add at least one IP to "IPs that can see it in Testing" first.'], 422);
            }

            $added = \App\Support\IpRange::normalise($ip) ?? $ip;
            $config['testers'] = [['ip' => $added, 'label' => 'My device (added when Testing was switched on)']];
        }

        $config['mode'] = $mode;
        $config['on'] = $mode !== 'off';
        $this->gifts->saveConfig($config);

        if ($mode !== 'off') {
            $this->gifts->compile();
        }

        return response()->json($this->payload() + ($added !== null ? ['added_ip' => $added] : []));
    }

    /**
     * POST /admin-api/free-gifts/testers {testers: [{ip, label}]} -- the
     * Testing list, replaced whole. Every address passes filter_var
     * FILTER_VALIDATE_IP (IPv4 and IPv6), is stored in its canonical form,
     * de-duplicated, at most FreeGifts::MAX_TESTERS. Emptying the list while
     * in Testing is refused rather than silently hiding the feature.
     */
    public function testers(Request $request): JsonResponse
    {
        $data = $request->validate([
            'testers' => ['present', 'array', 'max:' . FreeGifts::MAX_TESTERS],
            'testers.*.ip' => ['required', 'string', 'max:45'],
            'testers.*.label' => ['nullable', 'string', 'max:60'],
        ]);

        $list = [];
        foreach (array_values($data['testers']) as $i => $t) {
            $ip = trim((string) $t['ip']);

            if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                throw ValidationException::withMessages(['testers.' . $i . '.ip' => '"' . mb_substr($ip, 0, 45) . '" is not an IP address (IPv4 like 203.0.113.7, or IPv6).']);
            }

            $ip = \App\Support\IpRange::normalise($ip) ?? $ip;
            $list[$ip] ??= ['ip' => $ip, 'label' => trim((string) ($t['label'] ?? ''))];
        }

        $config = $this->gifts->freshConfig();

        if ($list === [] && $config['mode'] === 'testing') {
            throw ValidationException::withMessages(['testers' => 'Testing needs at least one IP. Switch the mode to Off first to empty the list.']);
        }

        $config['testers'] = array_values($list);
        $this->gifts->saveConfig($config);

        return response()->json($this->payload());
    }

    /**
     * POST /admin-api/free-gifts/extras {mode?, pop?, crit_on?, crit?, glow?, tabs?}
     * -- Overview -> Gift box popups (Lane GBX). The owner, 28 October: "i
     * need a switch also with TESTING phase, and my our IPs ... keep turn off
     * by default this feature." Each key is optional, so one control saves at
     * once; a value that is not one of its own options is REFUSED (422), and
     * what is stored goes through FreeGifts::extrasOf() regardless. Testing
     * uses the free gifts Testing list itself; with nobody on it the address
     * of the request -- the owner at this screen -- is put on it, as the
     * free gifts Mode does, and the answer says so (added_ip).
     */
    public function extras(Request $request): JsonResponse
    {
        $data = $request->validate([
            'mode' => ['sometimes', 'string', Rule::in(FreeGifts::MODES)],
            'pop' => ['sometimes', 'string', Rule::in(FreeGifts::EXTRA_POPS)],
            'crit' => ['sometimes', 'string', Rule::in(FreeGifts::EXTRA_CRITS)],
            'glow' => ['sometimes', 'string', Rule::in(FreeGifts::EXTRA_GLOWS)],
            // (2.60.624) The range boxes in the tabs design.
            'tabs' => ['sometimes', 'string', Rule::in(FreeGifts::EXTRA_TABS)],
            // (Lane GCR) Gifts Criteria popup: the homepage rows or the complete tabs.
            'crit_show' => ['sometimes', 'string', Rule::in(FreeGifts::EXTRA_CRIT_SHOWS)],
            'crit_on' => ['sometimes', 'boolean'],
            // (2.60.620) The space above the box in the cart panel: a whole number of px.
            'panel_gap' => ['sometimes', 'integer', 'min:0', 'max:' . FreeGifts::PANEL_GAP_MAX],
            // (2.60.621) View all / Gifts Criteria text size, phone and computer: whole px.
            'link_m' => ['sometimes', 'integer', 'min:' . FreeGifts::LINK_MIN, 'max:' . FreeGifts::LINK_MAX],
            'link_d' => ['sometimes', 'integer', 'min:' . FreeGifts::LINK_MIN, 'max:' . FreeGifts::LINK_MAX],
        ]);

        $config = $this->gifts->freshConfig();
        $added = null;

        if (($data['mode'] ?? null) === 'testing' && $config['testers'] === []) {
            $ip = (string) ($request->ip() ?? '');

            if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                return response()->json(['error' => 'Add at least one IP to "IPs that can see it in Testing" first.'], 422);
            }

            $added = \App\Support\IpRange::normalise($ip) ?? $ip;
            $config['testers'] = [['ip' => $added, 'label' => 'My device (added when Gift box popups went to Testing)']];
        }

        $config['extras'] = FreeGifts::extrasOf(array_merge($config['extras'], $data));
        $this->gifts->saveConfig($config);

        return response()->json($this->payload() + ($added !== null ? ['added_ip' => $added] : []));
    }

    /** POST /admin-api/free-gifts/settings -- Display and Homepage section. */
    public function settings(Request $request): JsonResponse
    {
        $textRules = [];
        foreach (array_keys(FreeGifts::TEXTS) as $key) {
            $textRules['texts.' . $key . '_en'] = ['required', 'string', 'max:160'];
            $textRules['texts.' . $key . '_ar'] = ['required', 'string', 'max:160'];
        }
        // (Lane GU) The urgency line under the box is one line.
        $textRules['texts.urgency_en'] = ['required', 'string', 'max:' . FreeGifts::URGENCY_MAX];
        $textRules['texts.urgency_ar'] = ['required', 'string', 'max:' . FreeGifts::URGENCY_MAX];

        $data = $request->validate([
            'show_value' => ['required', 'boolean'],
            'countries' => ['required', Rule::in(FreeGifts::COUNTRIES)],
            'basis' => ['required', Rule::in(FreeGifts::BASES)],
            'texts' => ['required', 'array'],
            'home' => ['required', 'array'],
            'home.on' => ['required', 'boolean'],
            // (Lane GU2) Optional: an older console keeps what is saved.
            'home.urgency' => ['sometimes', 'boolean'],
            'home.title_en' => ['required', 'string', 'max:160'], 'home.title_ar' => ['required', 'string', 'max:160'],
            'home.sub_en' => ['nullable', 'string', 'max:160'], 'home.sub_ar' => ['nullable', 'string', 'max:160'],
            'home.btn_en' => ['required', 'string', 'max:60'], 'home.btn_ar' => ['required', 'string', 'max:60'],
            'home.note_en' => ['nullable', 'string', 'max:160'], 'home.note_ar' => ['nullable', 'string', 'max:160'],
            // (Lane FGH) The background: optional, never refused, normalised by FreeGifts::homeBg().
            'home.bg' => ['sometimes'], 'home.c1' => ['sometimes'], 'home.c2' => ['sometimes'], 'home.c3' => ['sometimes'], 'home.strength' => ['sometimes'], 'home.width' => ['sometimes'], 'home.url' => ['nullable', 'string', 'max:500'],
            // "Gift box look" (Lane FG5): optional, so an older console that
            // does not send it keeps what is saved. Its values are never
            // refused, only normalised -- FreeGifts::lookOf() below.
            'look' => ['sometimes', 'array'],
        ] + $textRules);

        foreach (['line'] as $key) {
            foreach (['_en', '_ar'] as $lang) {
                if (! str_contains($data['texts'][$key . $lang], ':count')) {
                    throw ValidationException::withMessages(['texts.' . $key . $lang => 'Keep ":count" in this text: it is where the number goes.']);
                }
            }
        }

        $config = $this->gifts->freshConfig();
        $config['show_value'] = (bool) $data['show_value'];
        $config['countries'] = $data['countries'];
        $config['basis'] = $data['basis'];

        if (array_key_exists('look', $data)) {
            // Only its own keys, each a bool, one of its options or a clamped
            // integer; anything else falls back to the default.
            $config['look'] = FreeGifts::lookOf($data['look']);
        }

        foreach (array_keys(FreeGifts::TEXTS) as $key) {
            $config['texts'][$key . '_en'] = trim($data['texts'][$key . '_en']);
            $config['texts'][$key . '_ar'] = trim($data['texts'][$key . '_ar']);
        }

        $bgKeys = ['bg', 'c1', 'c2', 'c3', 'strength', 'width'];
        foreach (array_keys(FreeGifts::HOME) as $key) {
            if (in_array($key, $bgKeys, true)) {
                continue;
            }
            if ($key === 'urgency') {
                $config['home']['urgency'] = (bool) ($data['home']['urgency'] ?? $config['home']['urgency']);
                continue;
            }
            $config['home'][$key] = $key === 'on' ? (bool) $data['home']['on'] : trim((string) ($data['home'][$key] ?? ''));
        }
        // An older console that does not send them keeps what is saved.
        $config['home'] = array_merge($config['home'], FreeGifts::homeBg(array_merge(
            array_intersect_key($config['home'], array_flip($bgKeys)),
            array_intersect_key($data['home'], array_flip($bgKeys)),
        )));

        $this->gifts->saveConfig($config);

        return response()->json($this->payload());
    }

    /** POST /admin-api/free-gifts/ranges, PUT /admin-api/free-gifts/ranges/{id}. */
    public function saveRange(Request $request, ?int $id = null): JsonResponse
    {
        if ($id !== null && ! DB::table('free_gift_ranges')->where('id', $id)->exists()) {
            return response()->json(['error' => 'not_found'], 404);
        }

        if ($id === null && DB::table('free_gift_ranges')->count() >= self::MAX_RANGES) {
            return response()->json(['error' => 'At most ' . self::MAX_RANGES . ' ranges.'], 422);
        }

        $data = $request->validate([
            'min' => ['required', 'integer', 'min:0', 'max:1000000'],
            'max' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'label_en' => ['required', 'string', 'max:160'],
            'label_ar' => ['required', 'string', 'max:160'],
            'enabled' => ['required', 'boolean'],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'gifts' => ['present', 'array', 'max:' . self::MAX_GIFTS],
            // Not `distinct` on its own any more (Lane FGV): the pink and the
            // black of one product are two gifts. The PAIR is checked below.
            'gifts.*.product_id' => ['required', 'integer'],
            'gifts.*.variant_id' => ['nullable', 'integer', 'min:1'],
            'gifts.*.quantity' => ['required', 'integer', 'min:1', 'max:' . FreeGifts::MAX_QTY],
            // Lane FG4, internal only: the gift's box, and the range's criteria.
            'gifts.*.kind' => ['nullable', Rule::in(FreeGifts::KINDS)],
            // Main or backup (the owner, 23 October). Absent = main, as every gift was before.
            'gifts.*.role' => ['nullable', Rule::in(['primary', 'backup'])],
            'needs' => ['sometimes', 'nullable', 'array'],
            'needs.mask' => ['required_with:needs', 'integer', 'min:0', 'max:' . FreeGifts::MAX_NEED],
            'needs.mini' => ['required_with:needs', 'integer', 'min:0', 'max:' . FreeGifts::MAX_NEED],
            'needs.full' => ['required_with:needs', 'integer', 'min:0', 'max:' . FreeGifts::MAX_NEED],
        ]);

        $min = (int) $data['min'] * 100;
        $max = $data['max'] === null ? null : (int) $data['max'] * 100;

        /*
         * NO RANGE RESTRICTIONS -- the owner, 22 October: "the server should not
         * restrict the ranges. it's up to us how we set and what gap we set.
         * server should also calculate the range." Ranges saved one at a time
         * overlap for a moment while the owner moves a boundary (100-300 saved
         * before 300-499 becomes 301-500), and refusing that made the screen
         * unusable. Overlaps and gaps are allowed; FreeGifts::rangeFor() gives a
         * basket that two ranges cover the HIGHER range. A top amount typed
         * below the start is read the other way round rather than refused.
         */
        if ($max !== null && $max < $min) {
            [$min, $max] = [$max, $min];
        }

        $ids = array_map(static fn ($g) => (int) $g['product_id'], $data['gifts']);
        $found = $ids === [] ? collect() : Product::query()->whereIn('id', $ids)->get(['id', 'name', 'type', 'gift_kind'])->keyBy('id');

        /*
         * (Lane FGV) THE CHOSEN VARIATION. The owner, 27 October: "if we choose
         * variable product, then the system should give us option to choose the
         * variation ... the pink one we want to add in gifts". A product with
         * options used to be refused here outright ("pick a simple product"),
         * and the picker greyed it out, which is why it could never be added.
         * Now it must name one of ITS OWN variations -- read in one query --
         * and a variation that is not that product's, or does not exist, is
         * refused with nothing written. A simple product never carries one.
         */
        $variantIds = array_values(array_filter(array_map(static fn ($g) => (int) ($g['variant_id'] ?? 0), $data['gifts'])));
        $variantOwner = $variantIds === [] ? collect() : DB::table('product_variants')->whereIn('id', $variantIds)->pluck('product_id', 'id');
        $pairs = [];

        foreach ($data['gifts'] as $i => $g) {
            $p = $found[(int) $g['product_id']] ?? null;
            $vid = (int) ($g['variant_id'] ?? 0);

            if ($p === null) {
                throw ValidationException::withMessages(['gifts.' . $i . '.product_id' => 'That product does not exist (or was deleted).']);
            }

            if ($vid > 0 && (int) ($variantOwner[$vid] ?? 0) !== (int) $p->id) {
                throw ValidationException::withMessages(['gifts.' . $i . '.variant_id' => 'That variation does not belong to "' . $p->name . '". Choose one of its own variations.']);
            }

            if ($vid > 0 && $p->type !== 'variable') {
                throw ValidationException::withMessages(['gifts.' . $i . '.variant_id' => '"' . $p->name . '" has no variations; add it without one.']);
            }

            if ($vid === 0 && $p->type === 'variable') {
                throw ValidationException::withMessages(['gifts.' . $i . '.variant_id' => '"' . $p->name . '" has shades or sizes: choose which variation is the gift.']);
            }

            $pair = (int) $p->id . ':' . $vid;
            if (isset($pairs[$pair])) {
                throw ValidationException::withMessages(['gifts.' . $i . '.product_id' => 'The gifts.' . $i . '.product_id field has a duplicate value.']);
            }
            $pairs[$pair] = true;
        }

        /*
         * Each gift's type (Lane FG4). A gift sent WITHOUT a `kind` key (an
         * older screen) takes its product's remembered type; one sent with
         * kind null is the owner's "untagged" and stays so. A gift sent with a
         * type teaches its product that type for the next time it is added.
         */
        $kinds = [];
        $remember = [];
        foreach (array_values($data['gifts']) as $i => $g) {
            $raw = $request->input('gifts.' . $i);
            $kind = is_array($raw) && array_key_exists('kind', $raw)
                ? FreeGifts::kind($g['kind'] ?? null)
                : FreeGifts::kind($found[(int) $g['product_id']]->gift_kind ?? null);
            $kinds[$i] = $kind;

            if ($kind !== null && ($found[(int) $g['product_id']]->gift_kind ?? null) !== $kind) {
                $remember[$kind][] = (int) $g['product_id'];
            }
        }

        // Criteria: only when sent (an older screen leaves them as they are).
        $needs = null;
        if ($request->has('needs') && is_array($data['needs'] ?? null)) {
            foreach (FreeGifts::KINDS as $kind) {
                $needs['need_' . $kind] = (int) $data['needs'][$kind];
            }
        } elseif ($request->has('needs')) {
            $needs = ['need_mask' => null, 'need_mini' => null, 'need_full' => null];
        }

        DB::transaction(function () use ($request, $id, $data, $min, $max, $kinds, $remember, $needs) {
            self::guard($request);

            $row = [
                'min_fils' => $min,
                'max_fils' => $max,
                'label_en' => trim($data['label_en']),
                'label_ar' => trim($data['label_ar']),
                'enabled' => (bool) $data['enabled'],
                'starts_at' => $data['starts_on'] ?? null,
                'ends_at' => $data['ends_on'] ?? null,
                'updated_at' => now(),
            ] + ($needs ?? []);

            if ($id === null) {
                $id = DB::table('free_gift_ranges')->insertGetId($row + [
                    'sort' => (int) DB::table('free_gift_ranges')->max('sort') + 1,
                    'created_at' => now(),
                ]);
            } else {
                DB::table('free_gift_ranges')->where('id', $id)->update($row);
            }

            DB::table('free_gift_range_items')->where('range_id', $id)->delete();

            foreach (array_values($data['gifts']) as $sort => $g) {
                DB::table('free_gift_range_items')->insert([
                    'range_id' => $id,
                    'product_id' => (int) $g['product_id'],
                ] + ((int) ($g['variant_id'] ?? 0) > 0 ? ['variant_id' => (int) $g['variant_id']] : []) + [
                    'quantity' => (int) $g['quantity'],
                    'kind' => $kinds[$sort] ?? null,
                    'role' => ($g['role'] ?? 'primary') === 'backup' ? 'backup' : 'primary',
                    'sort' => $sort,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            // Remembered per product: one statement per type, never per gift.
            // DB::table, so Product::saving() and updated_at are not touched.
            foreach ($remember as $kind => $productIds) {
                DB::table('products')->whereIn('id', $productIds)->update(['gift_kind' => $kind]);
            }
        });

        $this->gifts->compile();

        return response()->json($this->payload());
    }

    /** DELETE /admin-api/free-gifts/ranges/{id} */
    public function deleteRange(Request $request, int $id): JsonResponse
    {
        // Deleting the last range no longer switches the mode off (Lane FG3):
        // the mode is the owner's, and an empty set of ranges gives nothing.
        DB::transaction(function () use ($request, $id) {
            self::guard($request);
            DB::table('free_gift_ranges')->where('id', $id)->delete();
        });
        $this->gifts->compile();

        return response()->json($this->payload());
    }

    /** POST /admin-api/free-gifts/ranges/order {ids: [...]} -- the order the admin lists them in. */
    public function order(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'max:' . self::MAX_RANGES], 'ids.*' => ['integer', 'distinct']]);

        DB::transaction(function () use ($request, $data) {
            self::guard($request);
            foreach (array_values($data['ids']) as $sort => $rangeId) {
                DB::table('free_gift_ranges')->where('id', (int) $rangeId)->update(['sort' => $sort]);
            }
        });

        $this->gifts->compile();

        return response()->json($this->payload());
    }

    /**
     * POST /admin-api/free-gifts/ranges/{id}/move {at, dir, product_id, variant_id?, revision}
     *
     * (Lane GRD) The owner, 3 December 2026: "the gifts product should move up
     * and down ... changing the positions inside the boxes." One gift, one step,
     * inside its own box (its type and Main): it swaps places with the nearest
     * gift above or below it that shares that box, and nothing else moves.
     * The stored `sort` IS the shop's order -- compile() reads it, linesFor()
     * walks it (the higher gift is given first when a box holds more than the
     * criteria need) and fullFirst() keeps it within each type.
     *
     * Fails closed: the revision is REQUIRED here (a move made from an older
     * list would move the wrong row), the row at `at` must be the product the
     * screen named, and a backup is not moved (backups give most stock first,
     * so their order is not used). Only `sort` is written; the range and its
     * gifts are otherwise untouched, so no wording or type memory moves.
     */
    public function move(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'at' => ['required', 'integer', 'min:0', 'max:' . (self::MAX_GIFTS - 1)],
            'dir' => ['required', Rule::in(['up', 'down'])],
            'product_id' => ['required', 'integer', 'min:1'],
            'variant_id' => ['nullable', 'integer', 'min:1'],
            'revision' => ['required', 'string', 'max:64'],
        ]);

        if (! DB::table('free_gift_ranges')->where('id', $id)->exists()) {
            return response()->json(['error' => 'not_found'], 404);
        }

        $refusal = DB::transaction(function () use ($request, $id, $data): ?array {
            self::guard($request);

            $rows = DB::table('free_gift_range_items')->where('range_id', $id)->orderBy('sort')->orderBy('id')->get()->values();
            $at = (int) $data['at'];
            $row = $rows[$at] ?? null;

            if ($row === null || (int) $row->product_id !== (int) $data['product_id'] || (int) ($row->variant_id ?? 0) !== (int) ($data['variant_id'] ?? 0)) {
                return [409, ['ok' => false, 'code' => 'stale', 'error' => self::STALE, 'message' => self::STALE, 'revision' => FreeGifts::lockedRevision()]];
            }

            $box = static fn (object $r): string => (FreeGifts::kind($r->kind ?? null) ?? 'none') . '|' . (($r->role ?? 'primary') === 'backup' ? 'backup' : 'primary');

            if (str_ends_with($box($row), '|backup')) {
                return [422, ['error' => 'Backups are given most stock first, so their order is not used.']];
            }

            $step = $data['dir'] === 'up' ? -1 : 1;
            $to = $at + $step;
            while (isset($rows[$to]) && $box($rows[$to]) !== $box($row)) {
                $to += $step;
            }

            if (! isset($rows[$to])) {
                return [422, ['error' => $data['dir'] === 'up' ? 'This gift is already first in its box.' : 'This gift is already last in its box.']];
            }

            $order = $rows->all();
            [$order[$at], $order[$to]] = [$order[$to], $order[$at]];

            // Renumbered 0..n-1 in the new order: one write per row whose place changed.
            foreach ($order as $sort => $r) {
                if ((int) $r->sort !== $sort) {
                    DB::table('free_gift_range_items')->where('id', $r->id)->update(['sort' => $sort]);
                }
            }

            return null;
        });

        if ($refusal !== null) {
            return response()->json($refusal[1], $refusal[0]);
        }

        $this->gifts->compile();

        return response()->json($this->payload());
    }

    /** GET /admin-api/free-gifts/products?q= -- the picker: the whole catalogue, gift-only included. */
    public function products(Request $request): JsonResponse
    {
        $q = trim(mb_substr((string) $request->query('q', ''), 0, 80));
        // A select stores one of its own options: anything else is "all".
        $filter = in_array($request->query('filter'), ['gift', 'instock', 'used'], true) ? $request->query('filter') : 'all';
        // Lane FG4: by remembered type; `none` is untagged, anything else all.
        $kind = in_array($request->query('kind'), [...FreeGifts::KINDS, 'none'], true) ? $request->query('kind') : 'all';

        $rows = Product::query()
            ->with('brand:id,name')
            ->when($filter === 'gift', fn ($query) => $query->where('gift_only', true))
            ->when($filter === 'instock', fn ($query) => $query->where('stock_status', 'instock')
                ->where(fn ($w) => $w->where('manage_stock', false)->orWhere('stock', '>', 0)))
            // "Products used in gifts" (the owner, 22 Oct): every product that is,
            // or ever was, a gift -- on a range now, or tagged with a gift type
            // (a type is remembered the first time a product is picked and
            // saved). One query with a subselect; no per-range walk.
            ->when($filter === 'used', fn ($query) => $query->where(fn ($w) => $w
                ->whereIn('id', DB::table('free_gift_range_items')->select('product_id'))
                ->orWhereNotNull('gift_kind')))
            ->when($kind === 'none', fn ($query) => $query->whereNull('gift_kind'))
            ->when(in_array($kind, FreeGifts::KINDS, true), fn ($query) => $query->where('gift_kind', $kind))
            ->when($q !== '', function ($query) use ($q) {
                $like = '%' . addcslashes($q, '%_\\') . '%';
                $query->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('sku', 'like', $like)->orWhere('slug', 'like', $like));
            })
            ->orderByDesc('gift_only')
            ->orderBy('name')
            ->orderBy('id')
            ->limit($filter === 'used' ? 200 : 20)
            ->get(['id', 'name', 'slug', 'sku', 'brand_id', 'image', 'type', 'status', 'stock_status', 'manage_stock', 'stock', 'gift_only', 'gift_kind', 'price', 'sale_price', 'sale_starts_at', 'sale_ends_at']);

        // (Lane FGV) Each product with options lists its variations, all of
        // them in ONE query for the whole result, never one per product.
        $variants = FreeGifts::variantsOfProducts($rows->where('type', 'variable')->pluck('id')->all());

        return response()->json(['products' => $rows->map(fn (Product $p) => $this->productRow($p) + ($p->type === 'variable'
            ? ['variants' => array_map(fn ($v) => $this->variantRow($p, $v), $variants[(int) $p->id] ?? [])]
            : []))->values()]);
    }

    /** POST /admin-api/free-gifts/products/{id}/gift-only {on} -- the "Gift only (not for sale)" flag. */
    public function giftOnly(Request $request, int $id): JsonResponse
    {
        $product = Product::query()->find($id);

        if ($product === null) {
            return response()->json(['error' => 'not_found'], 404);
        }

        $on = $request->boolean('on');
        $product->gift_only = $on;

        // Product::saving() hides a gift-only product; switching the flag off
        // here is the owner putting it back on sale, so it is shown again.
        if (! $on) {
            $product->is_visible = true;
        }

        $product->save();

        return response()->json($this->payload());
    }

    /**
     * DELETE /admin-api/free-gifts/products/{id} -- (Lane GSX) deletes a GIFT-ONLY product (the owner, 27 Nov 2026:
     * "i need option to delete the gifts only product"). Refused for a product that is on sale: that one is
     * deleted from the catalogue, never from here. The product is soft-deleted (orders that gave it keep its
     * name and picture), it comes out of every range that gives it, and its gift stock row goes with it, so the
     * shop stops offering it at once and no range is left pointing at a deleted product. One write, in a
     * transaction; the answer is the screen's payload, so it repaints.
     */
    public function deleteProduct(int $id): JsonResponse
    {
        $product = Product::query()->find($id);

        if ($product === null) {
            return response()->json(['error' => 'not_found'], 404);
        }
        if (! $product->gift_only) {
            return response()->json(['error' => 'not_gift_only', 'message' => 'Only a gift-only product can be deleted here. "'.$product->name.'" is on sale in the shop: delete it from Catalog → Products.'], 422);
        }

        DB::transaction(function () use ($product): void {
            DB::table('free_gift_range_items')->where('product_id', $product->id)->delete();
            DB::table('product_gift_stocks')->where('product_id', $product->id)->delete();
            $product->delete();
        });
        // the shop reads the compiled ranges: rebuild them so it stops offering the gift now
        $this->gifts->compile();

        return response()->json($this->payload() + ['deleted' => ['id' => (int) $product->id, 'name' => (string) $product->name]]);
    }

    /**
     * POST /admin-api/free-gifts/products/{id}/gift-stock {stock: int|null} -- (Lane GST) the product's OWN gift
     * stock, set inline on Gift products (the owner, 25 Nov 2026: "edit instantly on the same page with one click
     * ... it should also count as separate quantity when we set on gifts page"). A number: gifts of this product
     * give from it alone and checkout takes their units from it (StockClaim::GIFT_SHELF), never from the shop
     * stock. Empty / null: the row goes and the product gives from its shop stock again, as before.
     */
    public function giftStock(Request $request, int $id): JsonResponse
    {
        if (! Product::query()->whereKey($id)->exists()) {
            return response()->json(['error' => 'not_found'], 404);
        }

        $raw = $request->input('stock');

        if ($raw === null || $raw === '') {
            DB::table('product_gift_stocks')->where('product_id', $id)->delete();

            return response()->json($this->payload());
        }

        $data = $request->validate(['stock' => ['required', 'integer', 'min:0', 'max:1000000']]);
        $stock = (int) $data['stock'];
        $now = now();

        DB::table('product_gift_stocks')->updateOrInsert(
            ['product_id' => $id],
            ['stock' => $stock, 'stock_status' => $stock > 0 ? 'instock' : 'outofstock', 'backorders' => false, 'updated_at' => $now],
        );
        DB::table('product_gift_stocks')->where('product_id', $id)->whereNull('created_at')->update(['created_at' => $now]);

        return response()->json($this->payload());
    }

    /** POST /admin-api/free-gifts/products -- a new gift-only product: name, brand, stock. */
    public function createProduct(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:160'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'stock' => ['nullable', 'integer', 'min:0', 'max:100000'],
            // The gift's own price, in dirhams: what "Show gift prices" strikes
            // through. Optional; a gift-only product is never sold at it.
            'price' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            // A picture from the Media Library upload (/admin-api/media/upload).
            // Scheme-checked: it becomes an <img src>, never a javascript: or data: URL.
            'image' => ['nullable', 'string', 'max:500', 'regex:#^(https?://|/(?!/))[^\s"\'<>]+$#i'],
        ], [
            'image.regex' => 'The photo must be an uploaded image (an http(s) address).',
        ]);

        $base = \Illuminate\Support\Str::slug($data['name']) ?: 'gift';
        $slug = $base;
        for ($n = 2; Product::withTrashed()->where('slug', $slug)->exists(); $n++) {
            $slug = $base . '-' . $n;
        }

        $product = new Product;
        $product->forceFill([
            'name' => trim($data['name']),
            'slug' => $slug,
            'brand_id' => $data['brand_id'] ?? null,
            'type' => 'simple',
            'status' => 'publish',
            'price' => isset($data['price']) ? (int) round((float) $data['price'] * 100) : 0,
            'image' => ($data['image'] ?? '') !== '' ? $data['image'] : null,
            'manage_stock' => ($data['stock'] ?? null) !== null,
            'stock' => $data['stock'] ?? null,
            'stock_status' => (($data['stock'] ?? null) === null || (int) $data['stock'] > 0) ? 'instock' : 'outofstock',
            'gift_only' => true,
            'is_visible' => false,
        ])->save();

        return response()->json($this->payload() + ['created' => $this->productRow($product->load('brand:id,name'))]);
    }

    /**
     * GET /admin-api/free-gifts/clicks?from=Y-m-d&to=Y-m-d&by=day|week|month
     * -- (2.60.627) the Clicks tab: how often shoppers used View all, Hide,
     * Gifts Criteria, its ranges and the gift photos, from gift_clicks (one row
     * per day x control x place x range) plus one aggregate over carts. The
     * period is capped at GiftClicks::MAX_DAYS. freegifts.view.
     */
    public function clicks(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'by' => ['nullable', 'string', Rule::in(GiftClicks::BY)],
        ]);
        $today = \App\Support\StoreTime::today();

        return response()->json(GiftClicks::report(
            (string) ($data['from'] ?? $today->subDays(6)->format('Y-m-d')),
            (string) ($data['to'] ?? $today->format('Y-m-d')),
            (string) ($data['by'] ?? 'day'),
        ));
    }

    /**
     * GET /admin-api/free-gifts/stats -- Overview's numbers, from data the shop
     * already keeps: the order's own gift lines (order_items.is_gift) and the
     * gift products' stock. FOUR queries whatever the number of orders, gifts
     * or ranges (FreeGiftsAdminTest pins 3 orders against 40). Real orders
     * only (Order::REAL_STATUSES): a failed or pending payment gave nothing.
     */
    public function stats(): JsonResponse
    {
        $since = now()->subDays(self::STATS_DAYS);
        $real = \App\Models\Order::REAL_STATUSES;

        $orders = (int) DB::table('orders')
            ->where('free_gift_count', '>', 0)
            ->whereIn('status', $real)
            ->where('created_at', '>=', $since)
            ->count();

        $lines = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('order_items.is_gift', true)
            ->whereIn('orders.status', $real)
            ->where('orders.created_at', '>=', $since)
            ->groupBy('order_items.product_id')
            ->selectRaw('order_items.product_id as product_id, MAX(order_items.name) as name, SUM(order_items.quantity) as units')
            ->orderByDesc('units')
            ->orderBy('order_items.product_id')
            ->get();

        $top = $lines->first();

        $usedIds = DB::table('free_gift_range_items')->distinct()->pluck('product_id')->map(fn ($id) => (int) $id)->all();
        // (Lane GST) a gift with its own gift stock is alerted on THAT number, the others on their shop stock
        $stock = $usedIds === [] ? collect() : Product::query()
            ->whereIn('id', $usedIds)
            ->select(['id', 'name', 'stock_status', 'manage_stock', 'stock'])
            ->selectSub(FreeGifts::giftStockSub(), FreeGifts::GIFT_STOCK_ATTR)
            ->get()
            ->filter(fn (Product $p) => ($g = FreeGifts::giftStockOf($p)) !== null
                ? $g <= self::LOW_STOCK
                : ($p->stock_status !== 'instock' || ($p->manage_stock && (int) $p->stock <= self::LOW_STOCK)))
            ->sortBy([fn ($a, $b) => (FreeGifts::giftStockOf($a) ?? (int) $a->stock) <=> (FreeGifts::giftStockOf($b) ?? (int) $b->stock), fn ($a, $b) => strcmp((string) $a->name, (string) $b->name)])
            ->values();

        return response()->json([
            'days' => self::STATS_DAYS,
            'low_stock' => self::LOW_STOCK,
            'orders' => $orders,
            'units' => (int) $lines->sum('units'),
            'top' => $top === null ? null : ['product_id' => (int) $top->product_id, 'name' => (string) $top->name, 'units' => (int) $top->units],
            'stock_alerts' => $stock->map(fn (Product $p) => [
                'id' => (int) $p->id,
                'name' => (string) $p->name,
                'stock' => ($g = FreeGifts::giftStockOf($p)) !== null ? $g : ($p->manage_stock ? (int) $p->stock : null),
                'level' => ($g !== null ? $g < 1 : ($p->stock_status !== 'instock' || ($p->manage_stock && (int) $p->stock < 1))) ? 'out' : 'low',
            ])->values(),
        ]);
    }

    /** GET /admin-api/free-gifts/brands -- the create form's brand list, asked for only when that form opens. */
    public function brands(): JsonResponse
    {
        return response()->json([
            'brands' => DB::table('brands')->orderBy('name')->orderBy('id')->limit(1000)->get(['id', 'name'])
                ->map(fn ($b) => ['id' => (int) $b->id, 'name' => (string) $b->name])->values(),
        ]);
    }

    /**
     * Amounts no enabled range covers, between two that do: "AED 300 - 300
     * gives nothing" when one band ends at 299 and the next starts at 301.
     * Below the first band is the shop's choice (no gift under AED 100) and
     * is not a gap. Whole dirhams, as the screen shows them. The screen runs
     * the same walk as you type; this is the server's copy of the answer.
     *
     * @return list<array{from:int,to:int}>
     */
    public static function gaps(iterable $ranges): array
    {
        $bands = [];
        foreach ($ranges as $r) {
            if ((bool) $r->enabled) {
                $bands[] = [intdiv((int) $r->min_fils, 100), $r->max_fils === null ? null : intdiv((int) $r->max_fils, 100)];
            }
        }
        usort($bands, static fn ($a, $b) => $a[0] <=> $b[0]);

        $gaps = [];
        $reach = null; // the last dirham covered so far; null before the first band
        foreach ($bands as [$min, $max]) {
            if ($reach !== null && $min > $reach + 1) {
                $gaps[] = ['from' => $reach + 1, 'to' => $min - 1];
            }
            if ($max === null) {
                break;
            }
            $reach = $reach === null ? $max : max($reach, $max);
        }

        return $gaps;
    }

    /**
     * (Lane OAG) THE OVERRIDE GUARD, one rule for the desk and the phone. The
     * owner, 28 October: "i almost edit from desktop and owner app both ...
     * so there will be no override things". Each screen sends the `revision`
     * it loaded (payload()); a save from an older one is refused with 409 and
     * NOTHING is written -- the caller's transaction rolls back. Called inside
     * that transaction, with the rows read FOR UPDATE, so two saves racing
     * from two devices cannot both pass. A request with no revision (an older
     * console still open) is let through as before.
     */
    private static function guard(Request $request): void
    {
        if (! $request->exists('revision') || $request->input('revision') === null) {
            return;
        }

        $current = FreeGifts::lockedRevision();

        $given = $request->input('revision');

        if (! is_scalar($given) || ! hash_equals($current, (string) $given)) {
            throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json([
                'ok' => false,
                'code' => 'stale',
                'error' => self::STALE,
                'message' => self::STALE,
                'revision' => $current,
            ], 409));
        }
    }

    /** What both screens say when a save is refused for being made from older data. */
    public const STALE = 'These gifts were changed on another device. Refresh to see the latest.';

    private function payload(): array
    {
        $ranges = DB::table('free_gift_ranges')->orderBy('sort')->orderBy('min_fils')->get();
        $items = DB::table('free_gift_range_items')->orderBy('sort')->orderBy('id')->get()->groupBy('range_id');
        $usedIds = $items->flatten(1)->pluck('product_id')->unique()->values()->all();

        $giftProducts = Product::query()
            ->with('brand:id,name')
            ->where(fn ($q) => $q->where('gift_only', true)->when($usedIds !== [], fn ($w) => $w->orWhereIn('id', $usedIds)))
            ->orderBy('name')
            ->orderBy('id')
            ->limit(200)
            ->select(['id', 'name', 'slug', 'sku', 'brand_id', 'image', 'type', 'status', 'stock_status', 'manage_stock', 'stock', 'gift_only', 'gift_kind', 'price', 'sale_price', 'sale_starts_at', 'sale_ends_at'])
            ->selectSub(FreeGifts::giftStockSub(), FreeGifts::GIFT_STOCK_ATTR)   // (Lane GST) same statement
            ->get();
        $byId = $giftProducts->keyBy('id');
        // (Lane FGV) The chosen variations on the ranges, one query, none when none.
        $variants = FreeGifts::variants($items->flatten(1)->pluck('variant_id')->filter()->all());

        $config = $this->gifts->freshConfig();

        return [
            'config' => $config,
            'checklist' => $this->gifts->checklist(),
            'ranges' => $ranges->map(fn ($r) => [
                'id' => (int) $r->id,
                'min' => intdiv((int) $r->min_fils, 100),
                'max' => $r->max_fils === null ? null : intdiv((int) $r->max_fils, 100),
                'label' => FreeGifts::rangeLabel(['min' => (int) $r->min_fils, 'max' => $r->max_fils === null ? null : (int) $r->max_fils]),
                'label_en' => (string) $r->label_en,
                'label_ar' => (string) $r->label_ar,
                'enabled' => (bool) $r->enabled,
                'starts_on' => $r->starts_at ? substr((string) $r->starts_at, 0, 10) : null,
                'ends_on' => $r->ends_at ? substr((string) $r->ends_at, 0, 10) : null,
                // Lane FG4: the criteria (null = none set) and each gift's box.
                'needs' => FreeGifts::needsOf($r),
                'gifts' => ($items[$r->id] ?? collect())->map(fn ($i) => array_merge([
                    'product_id' => (int) $i->product_id,
                    'quantity' => (int) $i->quantity,
                    'kind' => FreeGifts::kind($i->kind ?? null),
                    'role' => ($i->role ?? 'primary') === 'backup' ? 'backup' : 'primary',
                    'product' => isset($byId[$i->product_id]) ? $this->productRow($byId[$i->product_id]) : null,
                ], ((int) ($i->variant_id ?? 0) > 0 ? [
                    // (Lane FGV) The gift is this variation: the screen draws its
                    // name, photo and stock from `product` like any other gift.
                    'variant_id' => (int) $i->variant_id,
                    'product' => isset($byId[$i->product_id], $variants[(int) $i->variant_id]) ? $this->variantRow($byId[$i->product_id], $variants[(int) $i->variant_id]) : null,
                ] : [])))->values(),
            ])->values(),
            'gift_products' => $giftProducts->map(fn (Product $p) => $this->productRow($p) + [
                'used_in' => $items->filter(fn ($rows) => $rows->contains('product_id', $p->id))->keys()->map(fn ($k) => (int) $k)->values(),
            ])->values(),
            'gaps' => self::gaps($ranges),
            // (Lane OAG) What a save sends back, so it is refused if somebody else saved since.
            'revision' => FreeGifts::revisionOf($ranges, $items->flatten(1)),
            // The address the server sees for the person at this screen --
            // $request->ip(), the firewall's answer -- for "Add my current IP".
            'my_ip' => (string) (request()->ip() ?? ''),
            'low_stock' => self::LOW_STOCK,
            'can_manage' => ($admin = auth('admin')->user()) instanceof \App\Models\AdminUser
                && \App\Support\AdminRoles::can($admin, 'freegifts.manage'),
        ];
    }

    /**
     * (Lane FGV) One variation as the screen draws a gift: the product's row
     * with the variation's own name ("Product – Pink"), its "Colour: Pink",
     * photo, price and stock -- the same shelf FreeGifts::variantAvailable()
     * gives from -- and `type` "variation", so it is never "Has options".
     */
    private function variantRow(Product $p, \App\Models\ProductVariant $v): array
    {
        $v->setRelation('product', $p);
        $row = $this->productRow($p);
        $image = trim((string) $v->image) !== '' ? (string) $v->image : $row['image'];
        $counted = $v->manage_stock ? (int) $v->stock : ($p->manage_stock ? (int) $p->stock : null);

        return array_merge($row, [
            'name' => FreeGifts::giftName((string) $p->name, $v),
            'product_name' => (string) $p->name,
            'variant_id' => (int) $v->id,
            'variant_label' => FreeGifts::variantLabel($v, true),
            'image' => $image,
            'thumb' => $image !== '' ? \App\Support\ImageVariants::variantUrl($image, 200) : '',
            'type' => 'variation',
            'in_stock' => $v->stock_status === 'instock' && ($counted === null || $counted > 0),
            'stock' => $counted,
            'gift_stock' => null,   // (Lane GST) a chosen variation gives from its own shelf, as before
            'price' => Money::plain(max(0, (int) $v->effectivePrice())),
        ]);
    }

    private function productRow(Product $p): array
    {
        return [
            'id' => (int) $p->id,
            'name' => (string) $p->name,
            'brand' => (string) ($p->brand?->name ?? ''),
            'image' => (string) ($p->image ?? ''),
            'thumb' => $p->image ? \App\Support\ImageVariants::variantUrl((string) $p->image, 200) : '',
            'type' => (string) $p->type,
            'status' => (string) $p->status,
            'in_stock' => $p->stock_status === 'instock' && (! $p->manage_stock || (int) $p->stock > 0),
            'stock' => $p->manage_stock ? (int) $p->stock : null,
            'gift_only' => (bool) $p->gift_only,
            // (Lane GST) null = gives from the shop stock; a number = its own gift stock
            'gift_stock' => FreeGifts::giftStockOf($p),
            'gift_kind' => FreeGifts::kind($p->gift_kind ?? null),
            'price' => Money::plain(max(0, (int) $p->effectivePrice())),
        ];
    }
}
