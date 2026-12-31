<?php

declare(strict_types=1);

use App\Models\Post;
use App\Support\ArticleTables;

/*
 * The owner, 31 Dec 2026: "i need these proper table, with slightly table rows,
 * all left align, also must fit in mobile screens too".
 *
 * WHAT THE DEFECT LOOKED LIKE ON THE SHOP. The TXA article's tables had no style
 * at all: centred headings, no lines between rows, and at 390px a four-column
 * comparison squeezed into a column of one-word lines.
 *
 * MUTATION NOTES: drop the colspan guard -> the "left as written" case is red;
 * drop e() on the label -> the quote case is red; drop ArticleTables::label from
 * post.blade.php -> the page case is red (no data-label, no cards on a phone).
 */

it('copies each column name onto its body cells, once, and marks the table', function () {
    $html = '<table class="x"><thead><tr><th>What you see</th><th>Is <b>TXA</b> a good idea?</th></tr></thead><tbody>'
        .'<tr><td>Flat marks</td><td>Yes</td></tr><tr><td class="c">Scars</td><td>No</td></tr></tbody></table>';
    $out = ArticleTables::label($html);

    expect($out)->toStartWith('<table data-kbb-cards class="x"><thead>')
        ->and($out)->toContain('<td data-label="What you see">Flat marks</td><td data-label="Is TXA a good idea?">Yes</td>')
        ->and($out)->toContain('<td data-label="What you see" class="c">Scars</td>')
        ->and(ArticleTables::label($out))->toBe($out);
});

it('leaves a table it cannot label correctly exactly as written, and escapes the labels', function () {
    $span = '<table><thead><tr><th>A</th><th>B</th></tr></thead><tbody><tr><td colspan="2">x</td></tr></tbody></table>';
    $nohead = '<table><tr><td>Step</td><td>Product</td></tr></table>';
    expect(ArticleTables::label($span))->toBe($span)
        ->and(ArticleTables::label($nohead))->toBe($nohead)
        ->and(ArticleTables::label('<p>No tables</p>'))->toBe('<p>No tables</p>');

    $q = ArticleTables::label('<table><thead><tr><th>"Best" &lt;for&gt;</th><th>B</th></tr></thead><tbody><tr><td>x</td><td>y</td></tr></tbody></table>');
    expect($q)->toContain('<td data-label="&quot;Best&quot; &lt;for&gt;">x</td>');
});

it('draws the article tables left-aligned with lines, and as cards on a phone', function () {
    Post::query()->create(['slug' => 'tables', 'title' => 'Tables', 'excerpt' => 'x', 'tag' => 'Dark spots', 'author' => 'K-Beauty Bliss',
        'status' => 'published', 'published_at' => now()->subDay(),
        'body' => '<p>Intro</p><table><thead><tr><th>Product</th><th>TXA</th></tr></thead><tbody><tr><td>Serum</td><td>5%</td></tr></tbody></table>']);

    $html = (string) $this->get('/blog/tables/')->assertOk()->getContent();

    expect($html)->toContain('<table data-kbb-cards><thead><tr><th>Product</th><th>TXA</th></tr></thead><tbody><tr><td data-label="Product">Serum</td><td data-label="TXA">5%</td></tr>')
        ->and($html)->toContain('.kbb-journal .abody th,.kbb-journal .abody td{text-align:start;')
        ->and($html)->toContain('.kbb-journal .abody table:not([data-kbb-cards]){display:block;max-width:100%;overflow-x:auto}')
        ->and($html)->toContain('.kbb-journal .abody table[data-kbb-cards] td[data-label]::before{content:attr(data-label);');
});
