<?php

declare(strict_types=1);

namespace App\Services\Translation;

/**
 * "Ask to confirm address" (4 Dec 2026): the email the order screen sends and the page it opens, English and Arabic
 * in one list (the AddressCheckStrings shape). The page reuses the order-received card's field labels
 * (store.order_received.check_*) and the UAE number page's "closed" / "not found" lines, so those are not repeated.
 * InterfaceStrings takes the English, ArabicInterfaceDrafts the Arabic, 2028_03_01_100200_address_request_arabic
 * publishes the Arabic.
 */
final class AddressRequestStrings
{
    /** key (without `email.`) => [English, Arabic] */
    public const EMAIL = [
        'address_request.subject' => ['Please confirm your delivery address 📦', 'يرجى تأكيد عنوان التوصيل 📦'],
        'address_request.preheader' => ['One quick check so your parcel reaches you without a call.', 'تأكيد سريع ليصلك طلبك دون الحاجة لاتصال.'],
        'address_request.eyebrow' => ['Your order is almost on its way', 'طلبك في طريقه إليكِ قريباً'],
        'address_request.heading' => ['Is this the right address? 📦', 'هل هذا هو العنوان الصحيح؟ 📦'],
        'address_request.body_named' => ['Hi :name, thank you for your order! Before our courier sets off, please take a moment to check your delivery address. Apple Pay, Google Pay and cards sometimes send an old or incomplete one.', 'مرحباً :name، شكراً لطلبك! قبل أن يخرج المندوب، نرجو منكِ التأكد من عنوان التوصيل. أحياناً يرسل Apple Pay أو Google Pay أو البطاقة عنواناً قديماً أو غير مكتمل.'],
        'address_request.body_anon' => ['Hi, thank you for your order! Before our courier sets off, please take a moment to check your delivery address. Apple Pay, Google Pay and cards sometimes send an old or incomplete one.', 'مرحباً، شكراً لطلبك! قبل أن يخرج المندوب، نرجو منكِ التأكد من عنوان التوصيل. أحياناً يرسل Apple Pay أو Google Pay أو البطاقة عنواناً قديماً أو غير مكتمل.'],
        'address_request.row_have' => ['Address on your order', 'العنوان المسجّل في طلبك'],
        'address_request.button' => ['Update my address', 'تحديث عنواني'],
        'address_request.note' => ['Address already correct? No need to do anything. Or reply to this email with your address. Thank you! 💕', 'العنوان صحيح؟ لا داعي لأي إجراء. أو يمكنك الرد على هذه الرسالة بعنوانك. شكراً لك! 💕'],
    ];

    /** key (without `store.`) => [English, Arabic] */
    public const STORE = [
        'order_address.page_title' => ['Your delivery address', 'عنوان توصيل طلبك'],
        'order_address.heading' => ['Where should we deliver your order?', 'إلى أين نوصل طلبك؟'],
        'order_address.lead' => ['Check your address and update it in one step. 💕', 'تأكدي من عنوانك وحدّثيه بخطوة واحدة. 💕'],
    ];

    /** @return array<string, string> key => English, for InterfaceStrings' `store` group */
    public static function english(): array
    {
        return array_map(static fn (array $row): string => $row[0], self::STORE);
    }

    /** @return array<string, string> key => English, for InterfaceStrings' `email` group */
    public static function emailEnglish(): array
    {
        return array_map(static fn (array $row): string => $row[0], self::EMAIL);
    }

    /** @return array<string, string> `email.` / `store.` + key => Arabic, for ArabicInterfaceDrafts */
    public static function arabic(): array
    {
        $out = [];
        foreach (self::EMAIL as $key => [, $arabic]) {
            $out['email.' . $key] = $arabic;
        }
        foreach (self::STORE as $key => [, $arabic]) {
            $out['store.' . $key] = $arabic;
        }

        return $out;
    }

    /** @return array<string, array{0: string, 1: string}> full key => [English, Arabic], for the publishing migration */
    public static function rows(): array
    {
        $out = [];
        foreach (self::EMAIL as $key => $row) {
            $out['email.' . $key] = $row;
        }
        foreach (self::STORE as $key => $row) {
            $out['store.' . $key] = $row;
        }

        return $out;
    }
}
