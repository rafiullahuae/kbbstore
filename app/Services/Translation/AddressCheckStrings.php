<?php

declare(strict_types=1);

namespace App\Services\Translation;

/**
 * The order-received page's "check your delivery address" card (3 Dec 2026), English and Arabic in one list, the
 * DeliveryTimelineStrings shape: InterfaceStrings takes the English, ArabicInterfaceDrafts the Arabic, and
 * 2028_02_27_100600_address_check_arabic publishes the Arabic, written for the owner's Arabic shop.
 */
final class AddressCheckStrings
{
    /** key (without `store.`) => [English, Arabic] */
    public const ROWS = [
        'order_received.check_heading' => ['Please check your delivery address', 'يرجى التأكد من عنوان التوصيل'],
        'order_received.check_lead' => ['Paid with Apple Pay, Google Pay or a card? Your wallet may have sent an old address. Check it now so your parcel reaches you without a call.', 'دفعتِ عبر Apple Pay أو Google Pay أو البطاقة؟ قد تكون محفظتك أرسلت عنواناً قديماً. تأكدي منه الآن ليصلك طلبك دون الحاجة لاتصال.'],
        'order_received.check_ok' => ['Yes, it’s correct', 'نعم، العنوان صحيح'],
        'order_received.check_edit' => ['Edit address', 'تعديل العنوان'],
        'order_received.check_line1' => ['Building / Apartment or Villa', 'المبنى / الشقة أو الفيلا'],
        'order_received.check_line2' => ['Area / Street', 'المنطقة / الشارع'],
        'order_received.check_state' => ['Emirate', 'الإمارة'],
        'order_received.check_state_pick' => ['Choose your emirate', 'اختاري الإمارة'],
        'order_received.check_phone' => ['Phone', 'رقم الهاتف'],
        'order_received.check_save' => ['Update address', 'تحديث العنوان'],
        'order_received.check_cancel' => ['Cancel', 'إلغاء'],
        'order_received.check_done' => ['You’re all set now! We’ll deliver to this address.', 'تم، كل شيء جاهز! سنوصل طلبك إلى هذا العنوان.'],
        'order_received.check_failed' => ['We could not save that. Please check the fields and try again.', 'تعذّر الحفظ. يرجى التحقق من الحقول والمحاولة مرة أخرى.'],
    ];

    /** @return array<string, string> key => English, for InterfaceStrings */
    public static function english(): array
    {
        return array_map(static fn (array $row): string => $row[0], self::ROWS);
    }

    /** @return array<string, string> `store.` + key => Arabic, for ArabicInterfaceDrafts */
    public static function arabic(): array
    {
        $out = [];

        foreach (self::ROWS as $key => [, $arabic]) {
            $out['store.' . $key] = $arabic;
        }

        return $out;
    }
}
