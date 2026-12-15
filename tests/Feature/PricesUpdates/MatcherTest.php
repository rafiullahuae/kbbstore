<?php

declare(strict_types=1);

use App\Services\PriceWatch\Matcher;

/*
 * The defect on the shop (15 Dec 2026): "Abib - Collagen Eye Patch Jericho Rose Jelly" was suggested Chemist
 * Warehouse's "Abib Face Mask Collagen Gel Jericho Rose Jelly 35ml" -- four of six name words agreed, and a word
 * count was all that was asked. Every case below is a real listing on Chemist Warehouse, Aster, Noon or Amazon, or
 * the near-namesake that sits next to one. MUTATION: drop the type check in Matcher::score() and the face-mask row
 * is accepted; drop sizesAgree() and the 30ml / 10-patch / 330g rows are.
 */

function pxmScore(string $brand, string $name, string $desc, string $title): ?float
{
    return Matcher::score($brand, Matcher::product($brand, $name, $desc), $title);
}

dataset('refused', [
    'eye patch is not a face mask (the live defect)' => ['Abib', 'Abib - Collagen Eye Patch Jericho Rose Jelly', '<p><strong>Size:</strong> <span>60 pcs</span></p>', 'Abib Face Mask Collagen Gel Jericho Rose Jelly 35ml'],
    'same patch, other count' => ['Abib', 'Abib - Collagen Eye Patch Jericho Rose Jelly', '<p>Size:&nbsp;60 pcs</p>', 'Abib Collagen Eye Patch Jericho Rose Jelly 10 Patches'],
    'other size' => ['Abib', 'Abib Heartleaf Essence Calming Pump', 'Size: 50ml', 'Abib Heartleaf Essence Calming Pump 30ml'],
    'other size, our size in the name' => ['Aromatica', 'AROMATICA - Rosemary Scalp Scaling Shampoo 400ml', '', 'Aromatica Rosemary Scalp Scaling Shampoo 180ml'],
    'near-namesake' => ['Abib', 'Abib Heartleaf Essence Calming Pump', '', 'Abib Heartleaf Sun Essence Calming Drop 50ml'],
    'other variant, one word apart' => ['Abib', 'Abib Mild Acidic pH Sheet Mask Heartleaf Fit', '', 'Abib Mild Acidic pH Sheet Mask Jericho Rose Fit'],
    'other number' => ['numbuzin', 'numbuzin No.9 NAD+ Bio Lifting-sol Serum', '', 'numbuzin No.3 Skin Softening Serum 50ml'],
    'a set of two' => ['Abib', 'Abib Heartleaf Essence Calming Pump', 'Size: 50ml', 'Abib Heartleaf Essence Calming Pump 50ml Set of 2'],
    'a refill' => ['Abib', 'Abib Airy Sunstick Smoothing Bar', 'Size: 22g', 'Abib Airy Sunstick Smoothing Bar Refill 22g'],
    'pads, not the toner' => ['APRILSKIN', 'APRILSKIN Pink Aloe Vita C Toner', '', 'APRILSKIN Pink Aloe Vita C Toner Pad 70 pads'],
    'lip, not the face' => ['Abib', 'Abib PDRN Collagen Mask Glazed Jelly', '', 'Abib PDRN Collagen Lip Mask Glazed Jelly 11g'],
    'other brand' => ['Aromatica', 'Aromatica Rosemary Scalp Scrub 165g', '', 'COSRX Rosemary Scalp Scrub 165g'],
    'our size known, theirs not stated in that kind' => ['Abib', 'Abib Heartleaf Essence Calming Pump', 'Size: 50ml', 'Abib Heartleaf Essence Calming Pump 2 pcs'],
]);

it('refuses a page that is not the same product', function (string $brand, string $name, string $desc, string $title) {
    expect(pxmScore($brand, $name, $desc, $title))->toBeNull();
})->with('refused');

dataset('accepted', [
    'the right eye patch on Aster, 60 pieces' => ['Abib', 'Abib - Collagen Eye Patch Jericho Rose Jelly', '<p><strong>Size:</strong> <span>60 pcs</span></p>', "Abib Jericho Rose Jelly Collagen Eye Patches, Pack of 60's"],
    '30 pairs is 60 pieces' => ['Abib', 'Abib - Collagen Eye Patch Jericho Rose Jelly', 'Size: 60 pcs', 'Abib Collagen Eye Patch Jericho Rose Jelly 30 Pairs'],
    'Noon marketing tail' => ['Abib', 'Abib Heartleaf Essence Calming Pump', 'Size: 50ml', 'Abib Heartleaf Essence Calming Pump 50ml - Soothing Toner for Sensitive Skin, Korean Skincare'],
    'Noon promotion run into the card' => ['Abib', 'Abib Heartleaf Essence Calming Pump', '', 'abib Heartleaf Essence Calming Pump 50ml  50 Extra 15% cashback'],
    'SPF only on their listing' => ['Abib', 'Abib - Quick Sunstick Protection Bar', '', 'Abib SPF50+ PA++++ Quick Sunstick Protection Bar 22g'],
    'words in another order, filler added' => ['Abib', 'Abib Heartleaf Essence Calming Pump', '', 'Abib Heartleaf Calming Essence Pump Hydrating 50ml'],
    'a word written apart' => ['Abib', 'Abib Heartleaf Essence Calming Pump', '', 'Abib Heart Leaf Essence Calming Pump 50ml'],
    'Vita-C written two ways' => ['APRILSKIN', 'APRILSKIN Pink Aloe Vita C Toner', '', 'APRILSKIN Pink Aloe Vita-C Toner 200ml'],
    'Aster "with ..." tail' => ['Aromatica', 'AROMATICA - Rosemary Scalp Scrub', '', 'Aromatica Rosemary Natural Exfoliating Scalp Scrub With BHA 165g'],
    'en dash in our name' => ['Aromatica', 'AROMATICA – Rosemary Scalp Scaling Shampoo – 180ml', '', 'Aromatica Rosemary Scalp Scaling Shampoo 180ml'],
]);

it('accepts the same product however the site writes it', function (string $brand, string $name, string $desc, string $title) {
    expect(pxmScore($brand, $name, $desc, $title))->not->toBeNull();
})->with('accepted');

it('reads our size from the name first, then from the description\'s Size line', function () {
    expect(Matcher::product('Aromatica', 'Aromatica Rosemary Scalp Scrub 165g')['vol'])->toBe(['165g'])
        ->and(Matcher::product('Abib', 'Abib Collagen Eye Patch', '<p><strong>Size:</strong>&nbsp;<span class="x">60 pcs</span></p>')['cnt'])->toBe(['60pc'])
        ->and(Matcher::product('Abib', 'Abib Calming Pump', '<p>Size: 1.5L</p>')['vol'])->toBe(['1500ml']);
});

it('never suggests a page the owner called a wrong match', function () {
    $ours = Matcher::product('Abib', 'Abib Heartleaf Essence Calming Pump');
    $c = [['url' => 'u1', 'external_id' => 'A', 'title' => 'Abib Heartleaf Essence Calming Pump 50ml'],
        ['url' => 'u2', 'external_id' => 'B', 'title' => 'Abib Heartleaf Essence Calming Pump']];
    expect(Matcher::best('Abib', $ours, $c)['external_id'])->toBe('A')
        ->and(Matcher::best('Abib', $ours, $c, ['A'])['external_id'])->toBe('B')
        ->and(Matcher::best('Abib', $ours, $c, ['A', 'B']))->toBeNull();
});
