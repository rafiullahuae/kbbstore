<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BrandBanner;
use App\Services\BrandBanners;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Appearance → Banners → Brand banners: the switch that makes them replace the
 * homepage banner, the list (show on website, order) and each banner's editor.
 * Capabilities: banners.view / banners.manage through the admin-api/banners/**
 * rows in AdminCapabilities.
 */
class BrandBannerApiController extends Controller
{
    public function __construct(private BrandBanners $banners) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'on' => $this->banners->on(),
            'mobile_height' => $this->banners->mobileHeight(),
            'random' => $this->banners->randomStart(),
            'banners' => $this->banners->adminList(),
            'pictures' => $this->pictures(),
        ]);
    }

    public function switch(Request $request): JsonResponse
    {
        // The switch and the phone height share this endpoint (no new route).
        $data = $request->validate([
            'on' => ['sometimes', 'boolean'],
            'mobile_height' => ['sometimes', 'integer', 'min:40', 'max:90'],
            'random' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('random', $data)) {
            $this->banners->setRandomStart((bool) $data['random']);
        }

        if (array_key_exists('on', $data)) {
            $this->banners->setOn((bool) $data['on']);
        }

        if (array_key_exists('mobile_height', $data)) {
            $this->banners->setMobileHeight((int) $data['mobile_height']);
        }

        return response()->json(['ok' => true, 'on' => $this->banners->on(), 'mobile_height' => $this->banners->mobileHeight(), 'random' => $this->banners->randomStart()]);
    }

    public function create(Request $request): JsonResponse
    {
        $data = $request->validate(['product_id' => ['required', 'integer', 'min:1']]);
        $b = $this->banners->create((int) $data['product_id']);

        if ($b === null) {
            return response()->json(['ok' => false, 'error' => 'That product could not be found.'], 422);
        }

        return response()->json(['ok' => true, 'id' => $b->id, 'banners' => $this->banners->adminList()], 201);
    }

    public function update(Request $request, int $banner): JsonResponse
    {
        $b = BrandBanner::query()->find($banner);

        if ($b === null) {
            return response()->json(['ok' => false, 'error' => 'This banner no longer exists.'], 404);
        }

        $in = $request->only(['word', 'title', 'title_ar', 'side', 'side_ar', 'description', 'description_ar',
            'tags', 'tags_ar', 'button_url', 'colors', 'image', 'small', 'elements', 'active', 'product_id']);

        $r = $this->banners->save($b, $in);

        if (! $r['ok']) {
            return response()->json($r, 422);
        }

        return response()->json(['ok' => true, 'banners' => $this->banners->adminList()]);
    }

    public function order(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'max:200'], 'ids.*' => ['integer', 'min:1']]);
        $this->banners->reorder(array_map('intval', $data['ids']));

        return response()->json(['ok' => true]);
    }

    public function destroy(int $banner): JsonResponse
    {
        BrandBanner::query()->whereKey($banner)->delete();

        return response()->json(['ok' => true, 'banners' => $this->banners->adminList()]);
    }

    /** Products to make a banner for: name or brand matches, at most 12. Ids, names and brands only. */
    public function products(Request $request): JsonResponse
    {
        $q = trim(mb_substr((string) $request->query('q', ''), 0, 80));

        if (mb_strlen($q) < 2) {
            return response()->json(['products' => []]);
        }

        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
        $rows = DB::table('products as p')
            ->leftJoin('brands as b', 'b.id', '=', 'p.brand_id')
            ->where(fn ($w) => $w->where('p.name', 'like', $like)->orWhere('b.name', 'like', $like)->orWhere('p.slug', 'like', $like))
            ->orderByRaw("CASE WHEN p.status = 'publish' THEN 0 ELSE 1 END")
            ->orderBy('p.name')
            ->orderBy('p.id')
            ->limit(12)
            ->get(['p.id', 'p.name', 'p.status', 'b.name as brand']);

        return response()->json(['products' => $rows->map(fn ($r) => [
            'id' => (int) $r->id,
            'name' => (string) $r->name,
            'brand' => (string) ($r->brand ?? ''),
            'live' => $r->status === 'publish',
        ])->all()]);
    }

    /** The ingredient pictures that ship with the banners, for the picture picker. */
    private function pictures(): array
    {
        $out = [];

        foreach (glob(rtrim(public_path(), '/').'/uploads/brand-banners/*.webp') ?: [] as $f) {
            $name = basename($f);

            if (str_starts_with($name, 't-') || str_starts_with($name, 'p-')) {
                continue;
            }

            $out[] = ['src' => 'uploads/brand-banners/'.$name, 'url' => BrandBanners::src('uploads/brand-banners/'.$name), 'name' => pathinfo($name, PATHINFO_FILENAME)];
        }

        return $out;
    }
}
