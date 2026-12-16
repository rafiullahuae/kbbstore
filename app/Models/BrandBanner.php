<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One product banner in the brand banner rotation (Appearance → Banners →
 * Brand banners). The product's name, link and brand are read live from the
 * product; this row holds the banner's own words, colours and pictures.
 *
 * JSON columns are plain text so SQLite and MySQL store them the same way.
 */
class BrandBanner extends Model
{
    protected $table = 'brand_banners';

    protected $fillable = [
        'product_id', 'word', 'title', 'title_ar', 'side', 'side_ar', 'description', 'description_ar',
        'tags', 'tags_ar', 'button_url', 'colors', 'image', 'image_w', 'image_h', 'small', 'elements',
        'active', 'position',
    ];

    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'image_w' => 'integer',
            'image_h' => 'integer',
            'small' => 'boolean',
            'active' => 'boolean',
            'position' => 'integer',
        ];
    }
}
