<?php

declare(strict_types=1);

/*
 * The owner, 29 December 2026: "the seo desks, the new articles don't have any
 * images. it has generic some artwork that's it."
 *
 * What the defect looked like on the shop: the nine articles the SEO Desk
 * published drew the ✨ placeholder as their cover on the article page, the
 * Journal and "More from the Journal", and four were titled with the desk
 * card's label ("New article: ...", "Routine guide: ...").
 *
 * MUTATION: drop the "still has no cover" condition -> the owner's own cover is
 * replaced and the second case is red; drop the exact-title guard -> a title he
 * edited is overwritten and red; delete a poster from resources/blog-covers ->
 * the first case is red.
 */

use App\Models\Post;
use Illuminate\Support\Facades\DB;

function bcdMigration(): object
{
    return require database_path('migrations/2028_03_22_110000_blog_covers_desk_articles.php');
}

function bcdConst(string $name): array
{
    return (new ReflectionClassConstant(bcdMigration(), $name))->getValue();
}

it('ships a real 1600x800 poster for each of the nine desk articles', function () {
    $covers = bcdConst('COVERS');
    expect($covers)->toHaveCount(9);

    foreach ($covers as $slug => $file) {
        $path = resource_path('blog-covers/'.$file);
        expect(is_file($path))->toBeTrue($slug);
        $info = getimagesize($path);
        expect($info[0])->toBe(1600, $slug)->and($info[1])->toBe(800, $slug)->and($info['mime'])->toBe('image/webp', $slug)
            ->and(filesize($path))->toBeLessThan(120_000, $slug); // light: a cover is the page's largest picture
    }
});

it('sets a cover only where there is none, cleans only the desk-written titles, renders it, and is idempotent', function () {
    $public = public_path(bcdMigration()::DIR);
    $make = fn (string $slug, ?string $cover, string $title) => Post::query()->forceCreate(['slug' => $slug, 'title' => $title, 'body' => '<p>Body</p>',
        'cover' => $cover, 'status' => 'published', 'published_at' => now()->subDay()]);

    $eye = $make('best-korean-eye-cream-dark-circles-uae', null, 'Korean Eye Creams in the UAE: Which One Suits Your Dark Circles?');
    $sun = $make('best-korean-sunscreen-for-oily-skin-uae', '', 'New article: the best Korean sunscreens for oily skin in UAE heat');
    $owned = $make('korean-hair-scalp-care-routine-uae', '/uploads/products/his-own.webp', 'Korean Scalp and Hair Care in the UAE');
    $edited = $make('korean-skincare-routine-sensitive-skin-uae', null, 'Calm Skin, His Words');

    bcdMigration()->up();
    $cover = fn (Post $p) => DB::table('posts')->where('id', $p->id)->value('cover');
    $title = fn (Post $p) => DB::table('posts')->where('id', $p->id)->value('title');

    expect($cover($eye))->toBe('/uploads/blog-covers/best-korean-eye-cream-dark-circles-uae.webp')
        ->and(is_file($public.'/best-korean-eye-cream-dark-circles-uae.webp'))->toBeTrue()
        ->and($cover($sun))->toBe('/uploads/blog-covers/best-korean-sunscreen-for-oily-skin-uae.webp')
        ->and($cover($owned))->toBe('/uploads/products/his-own.webp')
        ->and($title($sun))->toBe('The Best Korean Sunscreens for Oily Skin in UAE Heat')
        ->and($title($edited))->toBe('Calm Skin, His Words')
        ->and($title($eye))->toBe('Korean Eye Creams in the UAE: Which One Suits Your Dark Circles?');

    $html = test()->get('/blog/best-korean-eye-cream-dark-circles-uae/')->assertOk()->getContent();
    expect($html)->toContain('blog-covers/best-korean-eye-cream-dark-circles-uae.webp');

    $snap = DB::table('posts')->orderBy('id')->get(['id', 'cover', 'title'])->toArray();
    bcdMigration()->up();
    expect(DB::table('posts')->orderBy('id')->get(['id', 'cover', 'title'])->toArray())->toEqual($snap);

    bcdMigration()->down();
    expect($cover($eye))->toBeNull()->and($cover($owned))->toBe('/uploads/products/his-own.webp')
        ->and($title($sun))->toBe('New article: the best Korean sunscreens for oily skin in UAE heat');

    foreach (glob($public.'/*.webp') ?: [] as $f) {
        @unlink($f);
    }
});

it('changes nothing on a shop without the articles', function () {
    bcdMigration()->up();
    expect(DB::table('posts')->count())->toBe(0);
});
