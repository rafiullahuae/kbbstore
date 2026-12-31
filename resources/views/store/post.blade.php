{{--
    AN ARTICLE, /blog/{slug}/, ON THE SHOP'S OWN LAYOUT.             (Lane BH)

    The owner: "on blog page, and on article page, the main header is not
    coming correct. i need the same as we have on all other pages. fix it on
    desktop + mobile both."

    Same defect and same fix as store/blog.blade.php, whose header note has the
    whole account: this was a standalone document with a hand-drawn 69px
    header (wordmark, three text links, a magnifier and a bag that both went to
    /shop/, a four-link burger drawer) and a one-line footer strip, where every
    other shop page draws the shared header, menu bar, mega menus, phone
    header, phone menu and footer. It now extends layouts/store.blade.php.

    THE <head> IS THE LAYOUT'S. Seo::render() runs there once, from the
    `$seoCtx` PageController::post() hands in -- the same context it used to
    render into `$seo` here -- so the title (and the editor's override with
    `%%title%%`), description, canonical, hreflang, og:image, Article and
    BreadcrumbList JSON-LD are the same tags. JournalSharedHeaderTest pins it.

    THE ARTICLE IS THE MARKUP IT WAS, byte for byte (StorefrontEnglishUnchanged-
    Test compares it), inside `.kbb-journal`, which every rule below is scoped
    to: the old sheet styled `h1`, `article`, `footer`, `.wrap`, `.head`,
    `.logo`, `.tool`, `.mnav` and `*` bare, and on the shared layout those would
    have reached the shop's own header and footer. The 720px reading measure
    stays on the article column; the related-posts row stays on the site width
    through the shared `.wrap`. --}}
@extends('layouts.store')

{{-- Computed before the styles are pushed, so the page's one stylesheet can carry this article's scroll highlight. --}}
@php
    /* "In this article" (Lane TOC): App\Support\ArticleContents reads the
       final body once, gives each listed heading an id and returns the list.
       Off (Content -> Blog Posts -> "In this article" panel) or under three
       headings, the body prints exactly as it did, with no ids added. One
       settings read from the request's memoised map; no query. Written as one
       PHP block flush with the directive so the page gains no whitespace. */
    $kbbBody = \App\Support\ArticleTables::label(\App\Support\DescriptionGallery::expand(\App\Support\BodyHeadings::demoteH1(\App\Support\Shortcodes::render($post->t('body') ?: '<p>' . e($post->t('excerpt')) . '</p>'))));
    $kbbToc = \App\Support\ArticleContents::build($kbbBody);
    $kbbTocOn = \App\Support\ArticleContents::shows($kbbToc['items'], $settings->get(\App\Support\ArticleContents::SETTING));
    $kbbSpy = $kbbTocOn ? \App\Support\ArticleContents::spyCss($kbbToc['items']) : '';
@endphp
@push('styles')
@verbatim
<style id="kbb-journal-css">
  /* The article's own sheet, scoped to its content (Lane BH). The colour
     tokens are NOT redeclared -- kbb.css carries the same values on :root and
     the owner's brand colour overrides them there; the three this page drew
     differently are restated on the wrapper. */
  .kbb-journal{--r-m:14px;--r-l:20px;--sh-m:0 6px 20px rgba(42,34,40,.08);font-size:14px;line-height:1.5;color:var(--ink)}
  .kbb-journal a{color:inherit}
  .kbb-journal article{max-width:720px;margin:0 auto;padding:34px 20px 20px}
  .kbb-journal .crumb{font-size:12.5px;color:var(--muted);margin-bottom:16px}.kbb-journal .crumb a{text-decoration:none}.kbb-journal .crumb a:hover{color:var(--pink-deep)}
  .kbb-journal .atag{display:inline-block;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--pink-deep);background:var(--pink-soft);padding:5px 12px;border-radius:99px}
  .kbb-journal h1{font-size:34px;font-weight:700;letter-spacing:-.02em;line-height:1.18;margin:14px 0 12px}
  .kbb-journal .ameta{font-size:12.5px;color:var(--muted);display:flex;gap:8px;align-items:center;margin-bottom:22px}
  .kbb-journal .cover{aspect-ratio:16/8;border-radius:var(--r-l);margin-bottom:28px;display:grid;place-items:center;font-size:56px;background:var(--cream);position:relative;overflow:hidden}
  /* The cover is a real image element when the post has a photograph. It is
     absolutely positioned so the emoji placeholder keeps the grid centring
     above, and object-fit:cover reproduces the `center/cover` it had as a
     background. */
  .kbb-journal .cover img,.kbb-journal .mcover img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;display:block}
  .kbb-journal .abody{font-size:16px;line-height:1.72;color:var(--ink)}
  .kbb-journal .abody p{margin:0 0 18px}
  .kbb-journal .abody h3{font-size:20px;font-weight:600;margin:28px 0 10px;letter-spacing:-.01em}
  .kbb-journal .abody b{font-weight:600}
  .kbb-journal .abody i{color:var(--ink-2)}
  /* Lists: the bullets hung outside the text column, to the left of every
     paragraph (16 October 2026, the PDRN post). An indent on the start side
     puts them inside it, in Arabic too. */
  .kbb-journal .abody ul,.kbb-journal .abody ol{padding-inline-start:1.4em;margin:0 0 18px}
  .kbb-journal .abody li{margin:0 0 4px}
  /* A body photograph scales into the column. Without it one plain <img> took
     this page's scrollWidth to 1220 at 390px and 1500 at 1280. `height:auto`
     is half the rule: WordPress writes width= and height= attributes, and
     constraining the width alone against a fixed height squashes the picture. */
  .kbb-journal .abody img{max-width:100%;height:auto}
  /* Body text links underlined (owner, 19 Oct 2026). Classless only: card, button and embed links carry a class. */
  .kbb-journal .abody a:not([class]){text-decoration:underline;text-decoration-thickness:1px;text-underline-offset:.2em}
  .kbb-journal .abody a:not([class]):hover{color:var(--pink-deep);text-decoration-thickness:2px}
  .kbb-journal .abody a:not([class]):has(img){text-decoration:none}
  .kbb-journal .abody .kbb-gal a:not([class]){text-decoration:none}
  /* Article tables (the owner, 31 Dec 2026: "proper table, with slightly
     table rows, all left align, also must fit in mobile screens too"). Until
     then a body <table> had no style at all: centred headings, no lines, rows
     run together. On a phone a table App\Support\ArticleTables could label
     becomes one card per row, each line under its column's name; any other
     table scrolls sideways inside its own box, never the page. */
  .kbb-journal .abody table{width:100%;border-collapse:separate;border-spacing:0;margin:18px 0 24px;font-size:14.5px;line-height:1.5;border:1px solid var(--line-2);border-radius:12px;overflow:hidden;background:#fff}
  .kbb-journal .abody th,.kbb-journal .abody td{text-align:start;vertical-align:top;padding:12px 14px;border-bottom:1px solid var(--line-2)}
  .kbb-journal .abody thead th{background:#FFF0F4;color:var(--ink);font-size:13.5px;font-weight:700}
  .kbb-journal .abody tbody tr:nth-child(even) td{background:#FFFAF8}
  .kbb-journal .abody tbody tr:last-child td,.kbb-journal .abody tbody tr:last-child th{border-bottom:0}
  @media(max-width:640px){
    .kbb-journal .abody table:not([data-kbb-cards]){display:block;max-width:100%;overflow-x:auto}
    .kbb-journal .abody table[data-kbb-cards]{border:0;border-radius:0;overflow:visible;background:none;font-size:14.5px}
    .kbb-journal .abody table[data-kbb-cards] thead{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
    .kbb-journal .abody table[data-kbb-cards] tbody,.kbb-journal .abody table[data-kbb-cards] tr,.kbb-journal .abody table[data-kbb-cards] td{display:block;width:auto}
    .kbb-journal .abody table[data-kbb-cards] tr{border:1px solid var(--line-2);border-radius:12px;margin:0 0 12px;overflow:hidden;background:#fff}
    .kbb-journal .abody table[data-kbb-cards] tbody tr td{display:grid;grid-template-columns:minmax(0,38%) minmax(0,1fr);column-gap:12px;background:#fff;padding:9px 14px;border-bottom:1px solid var(--line-2)}
    .kbb-journal .abody table[data-kbb-cards] tbody tr td:first-child{display:block;background:#FFF0F4;font-weight:600;padding:11px 14px}
    .kbb-journal .abody table[data-kbb-cards] tbody tr td:last-child{border-bottom:0}
    .kbb-journal .abody table[data-kbb-cards] td[data-label]::before{content:attr(data-label);font-size:12.5px;font-weight:600;line-height:1.5;color:var(--pink-deep);overflow-wrap:anywhere}
    .kbb-journal .abody table[data-kbb-cards] td[data-label]:first-child::before{content:none}
  }
  .kbb-journal .backrow{max-width:720px;margin:10px auto 0;padding:0 20px}
  .kbb-journal .backrow a{font-size:13px;font-weight:600;color:var(--pink-deep);text-decoration:none}
  .kbb-journal .more{border-top:1px solid var(--line-2);margin-top:40px;padding-top:30px}
  .kbb-journal .more h2{font-size:19px;font-weight:700;margin-bottom:16px}
  .kbb-journal .mgrid{display:grid;grid-template-columns:repeat(3,1fr);gap:20px}
  .kbb-journal .mcard{border:1px solid var(--line-2);border-radius:var(--r-l);overflow:hidden;text-decoration:none;color:var(--ink);transition:.2s var(--ease)}
  .kbb-journal .mcard:hover{box-shadow:var(--sh-m);transform:translateY(-3px)}
  .kbb-journal .mcover{aspect-ratio:16/10;display:grid;place-items:center;font-size:30px;background:var(--cream);position:relative;overflow:hidden}
  .kbb-journal .mc{padding:14px}.kbb-journal .mt{font-size:14px;font-weight:600;line-height:1.35}.kbb-journal .mtag{font-size:10.5px;font-weight:700;text-transform:uppercase;color:var(--pink-deep);margin-bottom:5px}
  /* The bottom gap the old footer strip's own margin-top:44px gave the page. */
  .kbb-journal > .wrap:last-child{padding-bottom:44px}
  @media(max-width:900px){.kbb-journal h1{font-size:26px}.kbb-journal .mgrid{grid-template-columns:1fr}}
  /* "In this article" (Lane TOC, the owner 29 Dec 2026: "the side sticky panel
     gone which had the titles links. bring it back for every blog"). Built in
     PHP by App\Support\ArticleContents; no script. A phone or tablet gets a
     closed <details> after the cover; a computer gets a panel beside the
     column that stays in view (position:sticky). 110px / 150px clear the shop's
     sticky header (93.5px on a computer, 127px on a phone, measured) -- the
     header's own rules are frozen and untouched. */
  .kbb-journal .abody [id]{scroll-margin-top:110px}
  .kbb-journal .kbb-toc-m{margin:0 0 24px;border:1px solid var(--line);border-radius:var(--r-m);background:var(--cream)}
  .kbb-journal .kbb-toc-m summary{cursor:pointer;padding:12px 16px;font-size:14px;font-weight:600;color:var(--ink)}
  .kbb-journal .kbb-toc-m[open] summary{border-bottom:1px solid var(--line-2)}
  .kbb-journal .kbb-toc ol{list-style:none;margin:0;padding:8px 0}
  .kbb-journal .kbb-toc li{margin:0}
  .kbb-journal .kbb-toc a{display:block;padding:7px 16px;font-size:13.5px;line-height:1.4;color:var(--ink-2);text-decoration:none;overflow-wrap:anywhere}
  .kbb-journal .kbb-toc .l3 a{padding-inline-start:30px;font-size:13px}
  .kbb-journal .kbb-toc a:hover{color:var(--pink-deep)}
  .kbb-journal .kbb-toc-d{display:none}
  @media(max-width:900px){.kbb-journal .abody [id]{scroll-margin-top:150px}}
  @media(min-width:1100px){
    .kbb-journal .kbb-toc-row{display:grid;grid-template-columns:minmax(0,720px) 260px;column-gap:40px;justify-content:center;align-items:start}
    .kbb-journal .kbb-toc-row>article,.kbb-journal .kbb-toc-row>.backrow{grid-column:1;width:100%}
    .kbb-journal .kbb-toc-m{display:none}
    .kbb-journal .kbb-toc-d{display:block;grid-column:2;grid-row:1/span 2;position:sticky;top:110px;margin-top:34px;max-height:calc(100vh - 130px);overflow:auto;overscroll-behavior:contain;border-inline-start:2px solid var(--blush,#FCE0E8)}
    .kbb-journal .kbb-toc-d .kbb-toc-h{padding:2px 16px 6px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--pink-deep)}
    .kbb-journal .kbb-toc-d ol{padding:0}
    .kbb-journal .kbb-toc-d a{padding:6px 16px}
  }
  /* The section being read is lit in the shop's pink (the owner, 30 Dec 2026:
     "while scroll, these titles should also change their color the same
     pink"). CSS only: scroll-driven animations, per-article timeline names from
     ArticleContents::spyCss(). --kt-a turns on when this heading crosses the
     upper third of the screen, --kt-b when the next one does; the link is pink
     while a - b is 1. A browser without them keeps the plain panel. rgb() and
     calc() are the old functions; nothing newer is used next to var(). */
  @supports (animation-timeline:view()) and (timeline-scope:--a){
    .kbb-journal .abody [id]{view-timeline-axis:block;view-timeline-inset:0 66%}
    .kbb-journal .kbb-toc a{--kt-on:calc(var(--kt-a) - var(--kt-b));animation-duration:auto;animation-timing-function:linear;animation-fill-mode:both;animation-range:entry 0% entry 100%;
      color:rgb(calc(94 + 99 * var(--kt-on)),calc(84 - 22 * var(--kt-on)),calc(90 + 9 * var(--kt-on)));
      box-shadow:inset 3px 0 0 rgba(193,62,99,var(--kt-on));background:rgba(252,224,232,calc(.6 * var(--kt-on)));border-radius:0 8px 8px 0}
    .kbb-journal .kbb-toc a:where([dir="rtl"] *){box-shadow:inset -3px 0 0 rgba(193,62,99,var(--kt-on));border-radius:8px 0 0 8px}
    .kbb-journal .kbb-toc a:hover{color:var(--pink-deep)}
  }
@endverbatim
@php echo $kbbSpy; @endphp
</style>
@endpush

@section('content')
<div class="kbb-journal">
@if($kbbTocOn)
<div class="kbb-toc-row">
@endif
<article id="article">
  
  <div class="crumb"><a href="{{ \App\Support\Url::to('/') }}">{{ __('store.breadcrumb.home') }}</a> / <a href="{{ \App\Support\Url::to(\App\Support\UrlScheme::blogIndex()) }}">{{ __('store.journal.nav_journal') }}</a></div>
  @if($post->tag)<span class="atag">{{ (class_exists(\App\Support\ArabicWording::class) ? \App\Support\ArabicWording::of($post->tag) : (string) ($post->tag)) }}</span>@endif
  <h1>{{ $post->t('title') }}</h1>
  <div class="ameta"><span>{{ (class_exists(\App\Support\ArabicWording::class) ? \App\Support\ArabicWording::of($post->author ?: 'K-Beauty Bliss') : (string) ($post->author ?: 'K-Beauty Bliss')) }}</span> · <span>{{ (class_exists(\App\Support\LocalDate::class) ? \App\Support\LocalDate::format($post->published_at, 'j F Y') : (($kbbD = $post->published_at) ? $kbbD->format('j F Y') : '')) }}</span></div>
  {{-- The hero photograph is a real <img>, not a CSS background.
       PageController::post() hands this same column to Seo::render as the
       article's `image`, so the page publishes it as og:image and as the
       schema.org Article.image — it tells Google there is a hero photograph
       here. A background-image is invisible to Google Images, so what the page
       claimed and what it could actually be indexed for did not match.
       No loading="lazy": this is the article's opening image, above the fold
       on every viewport, and lazy-loading the LCP element delays it. --}}
  @php
    $coverSrc = \App\Support\CoverImage::src($post->cover);
  @endphp
  <div class="cover" style="background:{{ \App\Support\CoverImage::background($post->cover) }}">
    @if($coverSrc)
      {{-- (Lane SPD) Its img-cache copies, so a phone takes a phone-sized file:
           the column is 720px less 20px a side, drawn 16:8 with cover; a 3x phone
           is asked for a 2x picture, as the product photograph is (2.60.465). --}}
      @php $coverSet = \App\Support\ImageVariants::coverSrcsetFor($coverSrc); @endphp
      <img src="{{ $coverSrc }}"@if ($coverSet !== '') srcset="{{ $coverSet }}" sizes="(max-width: 720px) and (min-resolution: 2.5dppx) calc((100vw - 40px) * 0.67), (max-width: 720px) calc(100vw - 40px), 680px"@endif alt="{{ $post->t('title') }}" width="1200" height="600" fetchpriority="high">
    @else
      {{ ['Routine' => '✍️', 'Ingredients' => '🌿', 'SPF' => '☀️', 'News' => '📰'][$post->tag] ?? '✨' }}
    @endif
  </div>
  {{-- @shortcodes for the same reason as store/page.blade.php: the directive
       names posts explicitly and no view was using it, so [kbb_products] or
       [kbb_block] in an article body reached the reader as literal text. The
       excerpt fallback keeps its e() — it is plain text from the admin list
       and is not markup. --}}
  {{-- BodyHeadings::demoteH1 wraps the shortcode expansion rather than the raw
       column: a [kbb_block] can itself carry an h1, so the demotion has to see
       the expanded HTML. The <h1> above is this page's own — an h1 in an
       article body made two of them. See App\Support\BodyHeadings.

       t(), not the column. `body` is one of TranslationStore::LONG_FIELDS:
       not in the map that every Arabic page loads, fetched by the one page
       that prints it. One article, one row, one query. --}}
@if($kbbTocOn)
  <details class="kbb-toc kbb-toc-m"><summary>{{ __('store.journal.contents') }}</summary><ol>@foreach($kbbToc['items'] as $kbbTi)<li{!! $kbbTi['level'] === 3 ? ' class="l3"' : '' !!}><a href="#{{ $kbbTi['id'] }}">{{ $kbbTi['text'] }}</a></li>@endforeach</ol></details>
@endif
  <div class="abody">{!! $kbbTocOn ? $kbbToc['html'] : $kbbBody !!}</div>
  @verbatim
</article>
@endverbatim
{{-- Straight to the index. "/blog" only 301s here, and a hardcoded root path
     drops the base prefix the staging subdirectory needs. --}}
<div class="backrow"><a href="{{ \App\Support\Url::to(\App\Support\UrlScheme::blogIndex()) }}">&larr; {{ __('store.journal.back_to_index') }}</a></div>
@if($kbbTocOn)
<aside class="kbb-toc kbb-toc-d" aria-label="{{ __('store.journal.contents') }}"><p class="kbb-toc-h">{{ __('store.journal.contents') }}</p><ol>@foreach($kbbToc['items'] as $kbbTi)<li{!! $kbbTi['level'] === 3 ? ' class="l3"' : '' !!}><a href="#{{ $kbbTi['id'] }}">{{ $kbbTi['text'] }}</a></li>@endforeach</ol></aside>
</div>
@endif
@verbatim

<div class="wrap">
@endverbatim
@unless($related->isEmpty())
  
  <div class="more" id="more">
    <h2>{{ __('store.journal.more_heading') }}</h2>
    <div class="mgrid" id="mgrid">
  
  @foreach($related as $r)
    <a class="mcard" href="{{ \App\Support\Url::to(\App\Support\UrlScheme::article($r->slug)) }}">
      @php
        $relSrc = \App\Support\CoverImage::src($r->cover);
      @endphp
      <div class="mcover" style="background:{{ \App\Support\CoverImage::background($r->cover) }}">
        @if($relSrc)
          @php $relSet = \App\Support\ImageVariants::coverSrcsetFor($relSrc); @endphp
          <img src="{{ $relSrc }}"@if ($relSet !== '') srcset="{{ $relSet }}" sizes="(max-width: 900px) and (min-resolution: 2.5dppx) calc((100vw - 40px) * 0.67), (max-width: 900px) calc(100vw - 40px), 380px"@endif alt="{{ $r->t('title') }}" width="400" height="250" loading="lazy">
        @else
          {{ ['Routine' => '✍️', 'Ingredients' => '🌿', 'SPF' => '☀️', 'News' => '📰'][$r->tag] ?? '✨' }}
        @endif
      </div>
      <div class="mc"><div class="mtag">{{ $r->tag }}</div><div class="mt">{{ $r->t('title') }}</div></div>
    </a>
  @endforeach
  @verbatim
    </div>
  </div>
  @endverbatim
@endunless

</div>

</div>
@endsection
