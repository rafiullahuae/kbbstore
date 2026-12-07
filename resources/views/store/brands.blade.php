{{--
    Brands — the directory at /brands/, and a single brand's
    landing page at /brands/{slug}/.

    One view, two modes, keyed on $brand. They share the breadcrumb, the
    heading block and the stylesheet below, and splitting them into two files
    would mean maintaining that CSS twice.

    URL Contract U-05: neither mode is a brand *archive*. The filterable
    product listing stays at /shop/?filter_brands={slug} — Brand::url() — and
    both modes link to it rather than reproducing it.
--}}
@extends('layouts.store')
@section('title', $brand ? $brand->t('name') : __('store.brands.all_heading'))

@push('styles')
    {{-- Only when there is a banner to draw. A brand with none configured —
         which is every brand until the owner turns one on — downloads nothing
         extra for a feature it is not using. --}}
    @if ($banner ?? null)
        @vite('resources/css/kbb/kbb-banner.css')
    @endif
{{-- The imported title header (Lane PT), at column 0 and on the directive's
     own line so a brand without one gains no bytes. --}}@if ($titleHeader ?? null)
@vite('resources/css/kbb/kbb-title-header.css')
@endif
@if ($brandPanel ?? null)
@vite('resources/css/kbb/kbb-brand-header.css')
@endif
@endpush

@section('content')
@php use App\Support\Url; @endphp

<div class="brw">
    @if ($brand)
        <nav class="brw-crumb" aria-label="{{ __('store.breadcrumb.label') }}">
            <a href="{{ Url::to('/') }}">{{ __('store.breadcrumb.home') }}</a> <span>&rsaquo;</span>
            <a href="{{ Url::to(\App\Support\UrlScheme::brandIndex()) }}">{{ __('store.breadcrumb.brands') }}</a> <span>&rsaquo;</span>
            <span aria-current="page">{{ $brand->t('name') }}</span>
        </nav>

        {{--
            The banner, when the owner has turned one on for this brand.

            It goes above the hero rather than replacing it: the hero's job is
            the logo and the link onward to the listing, and those are still
            wanted. What it does take over is the page's <h1> and standfirst,
            which is why the two below are conditional — a banner heading and a
            .brw-h1 both claiming to be the page's heading is two <h1>s on one
            document, and the one a crawler picks would be the one the owner
            did not design.

            :contained="false" because .brw already supplies the max-width and
            the side gutter.
        --}}
        <x-kbb-banner :banner="$banner ?? null" :contained="false" />
@if ($titleHeader ?? null)
<x-kbb-title-header :header="$titleHeader" :contained="false" />
@endif

{{-- COMPACT (Lane BH; the default until Lane BR2): "logo + name in one row, then description in another, that's it", the same short band on a phone as on a laptop -- no column. Appearance → Site layout → Brand page → Brand header style puts Classic back. --}}
{{-- PANEL, the default (Lane BR2): the banner as the background, a panel on it with the logo, the name beside it and the description under them; on a phone the logo and name in a pill and the description below. store/partials/brand-panel. --}}{{-- (Lane MBB) A brand's sale banner: the Medicube category's banner and gifts strip (App\Support\BrandSaleBanner), in the brand header's place, with the page's <h1> clipped to a pixel as on the category page. At column 0 so a brand without one prints byte for byte as before. --}}@if ($saleBanner ?? null)
<style id="kbb-csb-css">{!! \App\Support\CategorySaleBanner::CSS !!}.brw>.kbb-csbw{margin-top:0}</style><h1 class="kbb-csb-h">{{ $brand->t('name') }}</h1><div class="kbb-csbw">@include('partials.super-sale-banner', ['ssb' => $saleBanner])</div>
@elseif ($brandPanel ?? null)
@include('store.partials.brand-panel', ['brand' => $brand, 'panel' => $brandPanel, 'ring' => $brandRing ?? false, 'ringHex' => $brandRingHex ?? null, 'cta' => $brandCta ?? false])
@elseif (($brandHero ?? 'classic') === 'compact')
        <div class="brw-hero brw-hero--compact">
            <div class="brw-hero-row">
@include('store.partials.brand-logo', ['brand' => $brand, 'ring' => $brandRing ?? false, 'ringHex' => $brandRingHex ?? null])
@unless (($banner ?? null) || ($titleHeader ?? null))
                <h1 class="brw-h1">{{ $brand->t('name') }}</h1>
@endunless
            </div>
@if (! ($titleHeader ?? null) && ($brandDescription ?? '') !== '')
            <div class="brw-sub brw-desc">{!! $brandDescription !!}</div>
@endif
@if ($brandCta ?? false)
            <a class="brw-cta" href="{{ $brand->filterUrl() }}">{{ __('store.brands.shop_all', ['brand' => $brand->t('name')]) }}</a>
@endif
        </div>
@else
        <div class="brw-hero">
@include('store.partials.brand-logo', ['brand' => $brand, 'ring' => $brandRing ?? false, 'ringHex' => $brandRingHex ?? null])
            <div class="brw-hero-txt">
                @unless (($banner ?? null) || ($titleHeader ?? null))
                    <h1 class="brw-h1">{{ $brand->t('name') }}</h1>
                @endunless
                {{-- The description under the name: TitleHeader::brandDescription(), RichText-allowlisted HTML. Not when a title header already prints it. (2.60.376) --}}
                @if (! ($titleHeader ?? null) && ($brandDescription ?? '') !== '')
                    <div class="brw-sub brw-desc">{!! $brandDescription !!}</div>
                @endif
                {{--
                    The LISTING, not a second archive, and not this page.
                    Brand::filterUrl() -- /shop/?filter_brands={slug}, URL
                    Contract U-05. Off as shipped (Appearance → Page layout →
                    Brand page); the owner asked for it gone.
                --}}
                @if ($brandCta ?? false)
                <a class="brw-cta" href="{{ $brand->filterUrl() }}">{{ __('store.brands.shop_all', ['brand' => $brand->t('name')]) }}</a>
                @endif
            </div>
        </div>

@endif
        @if ($products->isEmpty())
            <p class="brw-empty">{{ __('store.brands.brand_empty') }}</p>
        @else
            <x-product-grid :products="$products" :heading="($brandPopular ?? false) ? __('store.brands.popular_heading') : null"
                            :more-url="($brandPopular ?? false) ? $brand->filterUrl() : null" :more-label="__('store.product_grid.view_all')" grid-id="brandGrid" :eager-first="! (($banner ?? null) || ($titleHeader ?? null) || ($saleBanner ?? null) || (($brandPanel ?? null) && ($brandPanel['image'] ?? null) !== null))" />
{{-- The rest of the brand, a batch at a time (Lane PR). Draws nothing when the brand fits on one page. At column 0 because StorefrontEnglishUnchangedTest byte-pins this page and an indented line leaves its indent behind. --}}@include('partials.listing-pager', ['page' => $page, 'lastPage' => $lastPage, 'urlFor' => $pageUrl, 'grid' => '#brandGrid'])
{{-- SEO → Keywords: Popular searches (Lane KW). Off unless the owner turns it on; prints nothing when off. Column 0 so the page stays byte-identical. --}}@include('partials.popular-searches', ['seoEntity' => 'brand:' . $brand->id])
        @endif
    @else
        <nav class="brw-crumb" aria-label="{{ __('store.breadcrumb.label') }}">
            <a href="{{ Url::to('/') }}">{{ __('store.breadcrumb.home') }}</a> <span>&rsaquo;</span> <span aria-current="page">{{ __('store.breadcrumb.brands') }}</span>
        </nav>

        <h1 class="brw-h1">{{ __('store.brands.all_heading') }}</h1>
        {{-- Built in BrandController::index(): published here AND as this page's <meta description>, so one call. Written on this line rather than above it because StorefrontEnglishUnchangedTest byte-pins this page and a comment on its own line leaves the newline and the indent behind. --}}<p class="brw-sub">{{ $subtitle }}</p>

        @if ($brands->isEmpty())
            <p class="brw-empty">{{ __('store.brands.none_yet') }}</p>
        @else
            {{--
                The count-derived numbers the grid is built from — see
                BrandController::gridMinimum(). --brw-count-min is the
                minmax() floor, which is the only thing deciding the column
                count: four brands get wide tiles across one tidy row,
                ninety-three get narrow ones. --brw-count-cap stops a handful
                of brands from being stretched across the whole 1180px
                container with an empty tail.

                They are named apart from the --brw-min/--brw-cap the rule
                actually reads, on purpose. An inline custom property beats
                every stylesheet declaration of the same name, media query
                included, so setting --brw-min here directly would make the
                phone breakpoint below a dead rule.
            --}}
            <div class="brw-grid" style="--brw-count-min:{{ (int) $gridMin }}px;--brw-count-cap:{{ $brands->count() * ((int) $gridMin + 12) }}px">
                @foreach ($brands as $item)
                    @php
                        $n = (int) $item->products_count;
                        // logos falls back to the name rather than rendering
                        // an empty tile, which is the ordinary case until the
                        // operator has uploaded ninety-three logos.
                        $showLogo = $display !== 'names' && $item->logo;
                        $showInitial = $display === 'auto' && ! $item->logo;
                        $showName = $display !== 'logos' || ! $item->logo;
                    @endphp
                    {{--
                        Every tile goes to the brand's own page now, including
                        the empty ones: the landing page still has the brand's
                        name, logo and description on it, which is more use
                        than the bare /shop/ the empty tiles used to fall back
                        to.
                    --}}
                    <a class="brw-card{{ $n === 0 ? ' is-empty' : '' }}"
                       href="{{ Url::to(\App\Support\UrlScheme::brand($item->slug)) }}">
                        @if ($showLogo || $showInitial)
                            <span class="brw-logo">
                                @if ($showLogo)
                                    <img src="{{ $item->logo }}" alt="{{ $item->t('name') }}" loading="lazy" decoding="async">
                                @else
                                    <span class="brw-initial">{{ mb_strtoupper(mb_substr($item->t('name'), 0, 1)) }}</span>
                                @endif
                            </span>
                        @endif
                        @if ($showName)
                            <span class="brw-name">{{ $item->t('name') }}</span>
                        @endif
                        <span class="brw-count">{{ $n > 0 ? trans_choice('store.brands.card_count', $n) : __('store.brands.card_coming_soon') }}</span>
                    </a>
                @endforeach
            </div>
        @endif
    @endif
</div>

{{-- ▲ IN THE HEAD, NOT AT THE FOOT OF THE BODY.                       (Lane LH)
     This block was pushed to 'scripts', so it arrived after the whole page:
     the brand page painted first with `.brw` at no top padding and then
     dropped 22px when this sheet landed -- Lane SX measured one layout shift
     of 0.015 at ~150-200 ms on laptops (.brw-ph__media, .brw-ph__panel and
     #brandGrid down 22px), and Lane LH reproduced it at 0.0154 (y 94 -> 116).
     Pushed to 'styles' it is in <head>, after kbb.css and this page's own
     brand-header/banner sheets exactly as before; the only head blocks it now
     precedes are the layout's appearance partials, and the one of those that
     names a .brw selector (the breadcrumb switches) outranks it on
     specificity either way. Not one rule changed. --}}@push('styles')
<style>
/* The brand landing and every brand page, on the site width.        Lane W1
   This carried its own 1180px — the sixth page-container value in the census in
   App\Services\SiteLayout. The vertical padding is this page's own and stays.

   THE SIDE PADDING MOVES TOO, from 18px to the shared --site-gutter, and that is
   a measured decision rather than tidiness. Left at 18px this container's row
   came to 1644px at a 1680px screen against the homepage rails' 1598px, and 46px
   is exactly enough to straddle the five/six boundary: the brand page rendered
   SIX columns where every other page rendered five. The owner asked for one
   extra column, not two, so the gutter is the same number everywhere and the
   count follows from one row width rather than from two. */
.brw{max-width:var(--site-max);margin-inline:auto;padding:22px var(--site-gutter) 60px}
.brw-crumb{font-size:12px;color:var(--muted);margin-bottom:14px}
.brw-crumb a{color:var(--muted)}
.brw-crumb span{margin:0 5px}
:root body .brw>.brw-crumb:not(:has(+.brw-h1)){margin-top:-16px;padding-top:0;padding-bottom:6px}{{-- (Lane BCS) A brand page's trail sits evenly between the header and what follows
   it — the owner, 7 December: "the breadcrum spacing issue, plz make minimal
   spacing, but equal up and down". It sat 29px under the header (this page's
   22px top padding plus the trail's own 5px) and 2px over the banner. Now the
   words are 8px from the header and 8px from the banner or brand header, at
   every width. (0,4,1) beats the breadcrumb sliders' (0,2,1) on brand pages
   only; the /brands/ index (trail followed by its heading) is left as it was.
   A trail switched off is display:none, so these margins never apply and that
   page is as it was too. A browser without :has() drops the rule: as before.
   The sale banner's own 2px top margin is zeroed beside the banner itself. --}}
.brw-h1{font-size:26px;margin:0 0 5px;color:var(--ink)}
.brw-sub{font-size:13px;color:var(--muted);margin:0 0 24px}
.brw-empty{font-size:14px;color:var(--muted)}
.brw-grid{display:grid;gap:12px;
  --brw-min:var(--brw-count-min,158px);
  --brw-cap:var(--brw-count-cap,100%);
  grid-template-columns:repeat(auto-fill,minmax(min(var(--brw-min),100%),1fr));
  max-width:min(100%,var(--brw-cap))}
.brw-card{display:flex;flex-direction:column;align-items:center;gap:9px;text-align:center;
  padding:20px 14px 16px;border:1px solid var(--line);border-radius:12px;background:#fff;
  text-decoration:none;transition:border-color .16s,transform .16s}
.brw-card:hover{border-color:var(--blush);transform:translateY(-2px)}
.brw-card.is-empty{opacity:.55}
.brw-logo{width:62px;height:62px;border-radius:50%;background:var(--cream);display:grid;place-items:center;overflow:hidden;flex:none}
.brw-logo img{width:100%;height:100%;object-fit:contain;padding:7px}
.brw-logo--lg{width:96px;height:96px}
.brw-initial{font-size:22px;color:var(--pink)}
.brw-logo--lg .brw-initial{font-size:34px}
.brw-name{font-size:13.5px;color:var(--ink);line-height:1.35}
.brw-count{font-size:11px;color:var(--muted)}
.brw-hero{display:flex;align-items:center;gap:20px;margin-bottom:28px}
.brw-hero .brw-h1{margin-bottom:7px}
.brw-hero .brw-sub{margin-bottom:14px;max-width:62ch}
.brw-desc p{margin:0 0 6px}.brw-desc p:last-child{margin-bottom:0}
.brw-cta{display:inline-block;padding:10px 20px;border-radius:999px;background:var(--pink);
  color:#fff;font-size:13px;text-decoration:none}
.brw-cta:hover{filter:brightness(.94)}
@media (max-width:520px){
  /* Below this the count-derived floor stops helping: a 240px tile on a
     375px screen is one column of very tall cards. Two columns of 132px is
     the sane phone layout at every brand count, so the phone overrides both
     the floor and the cap rather than the whole rule. */
  .brw-grid{--brw-min:132px;--brw-cap:100%;gap:10px}
  .brw-logo{width:52px;height:52px}
  .brw-logo--lg{width:72px;height:72px}
  .brw-hero{flex-direction:column;align-items:flex-start;gap:14px}
}
/* The ring (Lane BH): a white gap, then 3px of the brand's colour, drawn with
   box-shadow so the circle keeps its size and nothing around it moves. The
   colour is --brw-ring from the logo's own style attribute, or the shop pink. */
.brw-logo--ring{box-shadow:0 0 0 2px #fff,0 0 0 5px var(--brw-ring,var(--pink));margin:0 5px}
/* Compact (Lane BH): row 1 the logo and the name, row 2 the description. A
   block, not a flex column, at every width -- there is no stacking rule. */
.brw-hero--compact{display:block;margin-bottom:18px}
.brw-hero-row{display:flex;align-items:center;gap:12px;min-width:0}
.brw-hero--compact .brw-logo--lg{width:56px;height:56px}
.brw-hero--compact .brw-logo--lg .brw-initial{font-size:22px}
.brw-hero--compact .brw-logo img{padding:5px}
.brw-hero--compact .brw-h1{margin:0;font-size:24px;line-height:1.2;min-width:0;overflow-wrap:anywhere}
.brw-hero--compact .brw-sub{margin:12px 0 0;max-width:none;line-height:1.55}
.brw-hero--compact .brw-cta{margin-top:12px}
@media (max-width:520px){
  .brw-hero--compact{margin-bottom:14px}
  .brw-hero-row{gap:10px}
  .brw-hero--compact .brw-logo--lg{width:44px;height:44px}
  .brw-hero--compact .brw-logo--lg .brw-initial{font-size:18px}
  .brw-hero--compact .brw-logo img{padding:4px}
  .brw-hero--compact .brw-h1{font-size:20px}
  .brw-hero--compact .brw-sub{margin-top:10px;font-size:12.5px;line-height:1.5}
}
</style>
@endpush
@endsection
