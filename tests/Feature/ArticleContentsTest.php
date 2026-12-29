<?php

declare(strict_types=1);

use App\Support\ArticleContents;

/*
 * App\Support\ArticleContents on its own: what it lists and the ids it gives
 * the body (Lane TOC; the owner, 29 Dec 2026: "the side sticky panel gone which
 * had the titles links. bring it back for every blog and onwards").
 *
 * WHAT THE DEFECT LOOKED LIKE ON THE SHOP. An article page had no contents
 * panel at all, and its headings had no ids, so there was nothing a link could
 * land on: /blog/<slug>/#anything opened at the top of the page.
 *
 * MUTATION NOTES, run in this lane's worktree:
 *   - drop the `isset($used[$id])` loop          -> "de-duplicates" is red (two id="routine").
 *   - stop keeping an existing id                 -> "keeps the id" is red.
 *   - always list h3s ($withH3 = true)            -> "lists h2 only" is red (FAQ questions listed).
 *   - never list h3s ($withH3 = false)            -> "falls back to h3" is red (WordPress h3 post: no entries).
 *   - remove the \p{M} strip in slug()            -> the Arabic case is red ("تسو-قي").
 *   - shows() without the MIN_HEADINGS check      -> "three or more" is red.
 *   - enabled() reading null as off               -> "absent switch is on" is red.
 */

it('gives every h2 an id slugged from its text and lists them in order', function () {
    $r = ArticleContents::build('<p>Intro</p><h2>Why it works</h2><p>a</p><h2 class="x">Double cleansing, done right</h2><h2>Shop the products</h2>');

    expect($r['items'])->toBe([
        ['id' => 'why-it-works', 'text' => 'Why it works', 'level' => 2],
        ['id' => 'double-cleansing-done-right', 'text' => 'Double cleansing, done right', 'level' => 2],
        ['id' => 'shop-the-products', 'text' => 'Shop the products', 'level' => 2],
    ])->and($r['html'])->toContain('<h2 id="why-it-works">Why it works</h2>')
        ->and($r['html'])->toContain('<h2 id="double-cleansing-done-right" class="x">');
});

it('lists h2 only when there are three or more, so the FAQ questions under one h2 are not a second FAQ', function () {
    $r = ArticleContents::build('<h2>One</h2><h2>Two</h2><h2>Frequently asked questions</h2><h3>Can I skip toner?</h3><p>x</p>');

    expect(array_column($r['items'], 'text'))->toBe(['One', 'Two', 'Frequently asked questions'])
        ->and($r['html'])->toContain('<h3>Can I skip toner?</h3>');
});

it('falls back to h3 for an imported WordPress post written in h3s', function () {
    // The live "biggest skincare mistakes" post: eight h3s and no h2.
    $r = ArticleContents::build('<h3>1. Forgetting sunscreen</h3><p>a</p><h3>2. Exfoliating too often</h3><h3>3. Skipping eye cream</h3>');
    expect(array_column($r['items'], 'id'))->toBe(['1-forgetting-sunscreen', '2-exfoliating-too-often', '3-skipping-eye-cream'])
        ->and(array_column($r['items'], 'level'))->toBe([2, 2, 2]);

    // "heartleaf extract": three h3s, then two h2s -- an h3 after an h2 nests.
    $r = ArticleContents::build('<h3>Heritage</h3><h3>Science</h3><h2>Products</h2><h3>Serum</h3><h2>Conclusion</h2>');
    expect(array_column($r['items'], 'level'))->toBe([2, 2, 2, 3, 2]);
});

it('keeps the id a heading already has and de-duplicates the ones it makes', function () {
    $r = ArticleContents::build('<p id="routine">x</p><h2 id="keep-me">Routine</h2><h2>Routine</h2><h2>Routine</h2><h2>More</h2>');

    expect(array_column($r['items'], 'id'))->toBe(['keep-me', 'routine-2', 'routine-3', 'more-2'])
        ->and($r['html'])->toContain('<h2 id="keep-me">Routine</h2>');
});

it('slugs Arabic headings into readable anchors, vowel marks dropped', function () {
    $r = ArticleContents::build('<h2>تسوّقي المنتجات</h2><h2>الأسئلة الشائعة</h2><h2>واقي شمس فعلًا</h2>');

    expect(array_column($r['items'], 'id'))->toBe(['تسوقي-المنتجات', 'الأسئلة-الشائعة', 'واقي-شمس-فعلا']);
});

it('reads text out of markup and entities, and skips an empty heading', function () {
    $r = ArticleContents::build('<h2><strong>Toners &amp; essences</strong></h2><h2> </h2><h2>B</h2><h2>C</h2>');

    expect($r['items'][0])->toBe(['id' => 'toners-essences', 'text' => 'Toners & essences', 'level' => 2])
        ->and(count($r['items']))->toBe(3)
        ->and($r['html'])->toContain('<h2> </h2>');
});

it('leaves a body with no headings exactly as it was', function () {
    $body = '<p>Only text, and a <table><tr><td>Table of Contents</td></tr></table></p>';

    expect(ArticleContents::build($body))->toBe(['html' => $body, 'items' => []]);
});

it('shows the panel at three or more entries, and an absent switch is on', function () {
    $three = array_fill(0, 3, ['id' => 'a', 'text' => 'a', 'level' => 2]);

    expect(ArticleContents::shows($three, null))->toBeTrue()
        ->and(ArticleContents::shows(array_slice($three, 0, 2), null))->toBeFalse()
        ->and(ArticleContents::shows($three, '0'))->toBeFalse()
        ->and(ArticleContents::shows($three, false))->toBeFalse()
        ->and(ArticleContents::shows($three, 0))->toBeFalse()
        ->and(ArticleContents::shows($three, '1'))->toBeTrue()
        ->and(ArticleContents::enabled(null))->toBeTrue();
});
