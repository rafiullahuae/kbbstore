<?php

declare(strict_types=1);

use App\Support\BrandPanel;

/*
 * The owner, 2 January 2027, on the blog page:
 *
 *   "replace the journal in footer to Blog / Kbeauty Tips. and u can see in
 *    the thumnails the text is cutting from sides, same happening inside the
 *    article page too."
 *
 * WHAT IT LOOKED LIKE. The article posters are 1600x800 (2:1) with the
 * headline set across them; the blog cards and the article's "More articles"
 * cards framed them at 16:10 with object-fit:cover, which cuts a tenth off
 * each side -- "Tranexamic" read "anexamic". And the blog's header card sat
 * on the left of a band with no picture, half of it empty (his arrow).
 *
 * MUTATIONS: put 16/10 back on either frame, the footer string back to
 * 'Journal', or drop the centring in BrandPanel::forJournal(), and this is red.
 */

it('frames every cover at the posters\' own 2:1, so no headline is cut', function () {
    $blog = (string) file_get_contents(resource_path('views/store/blog.blade.php'));
    $post = (string) file_get_contents(resource_path('views/store/post.blade.php'));

    expect($blog)->toContain('.kbb-journal .cover{aspect-ratio:2/1;')
        ->and($post)->toContain('.kbb-journal .mcover{aspect-ratio:2/1;')
        ->and($post)->toContain('.kbb-journal .cover{aspect-ratio:16/8;');
});

it('names the footer link Blog / K-beauty Tips', function () {
    expect(__('store.footer.link_journal'))->toBe('Blog / K-beauty Tips');
    $this->get('/')->assertOk()->assertSee('<a href="/blog/">Blog / K-beauty Tips</a>', false);
});

it('centres the Journal header card when the header has no picture, and leaves a chosen position alone', function () {
    $panel = BrandPanel::forJournal(['pg_blog' => 'panel'], 'Skincare tips', 'Honest guides');
    expect($panel['class'])->toContain('brw-ph--px-center')->toContain('brw-ph--noimg');

    $right = BrandPanel::forJournal(['pg_blog' => 'panel', 'pg_panel_x' => 'right'], 'Skincare tips', 'Honest guides');
    expect($right['class'])->toContain('brw-ph--px-right')->not->toContain('brw-ph--px-center');
});
