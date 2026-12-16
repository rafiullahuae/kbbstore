<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Stands where a BannerSet stands on the homepage when brand banners replace
 * the default banner, answering the three things home.blade.php asks of
 * `$bnSection[0]`: kind(), homePartial() and homeSectionStyle(). Because the
 * page keeps ONE banner variable, everything keyed on it (the quiet H1, the
 * hero standing down, the gift strip and trust strip under the banner) works
 * unchanged and there is never a second banner on the page.
 */
final class BrandBannerSet
{
    public function kind(): string
    {
        return 'brand';
    }

    public function homePartial(): string
    {
        return 'partials.home.brand-banner';
    }

    /** No band between the header and the banner, as for the picture banners. */
    public function homeSectionStyle(): string
    {
        return 'padding-top:0';
    }
}
