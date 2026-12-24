<?php

namespace App\Support;

class LocalizedText
{
    public const PHRASE = '/[\x{0600}-\x{06ff}](?:[\x{0600}-\x{06ff} \t،؛؟.!…:()\/+–·\d-]*[\x{0600}-\x{06ff}])?[؟.!…]?/u';

    public static function display(?string $text): string
    {
        $text ??= '';
        if (! app()->bound('request') || request()->attributes->get('ohon_language') !== 'en') {
            return $text;
        }

        return preg_replace_callback(self::PHRASE, fn ($phrase) => __($phrase[0]), $text) ?? $text;
    }

    public static function browserDictionary(): array
    {
        $keys = [
            'أدخل حرفين على الأقل.',
            'أدخل الاسم بالعربية أو الإنجليزية.',
            'أضف فردًا وحدّد رب الأسرة.',
            'اختر من النتائج المتاحة.',
            'الاسم',
            'العنوان',
            'المسح بالكاميرا غير متاح في هذا المتصفح. اكتب الهوية أو استخدم قارئ',
            'الهاتف',
            'تعذّر البحث. أعد المحاولة.',
            'تعذّر تشغيل الكاميرا. اكتب رقم الهوية في خانة البحث.',
            'تعذّرت قراءة الرمز. جرّب إدخال الهوية.',
            'تكرر رقم هوية في قائمة الأفراد.',
            'جارٍ البحث…',
            'جارٍ التنفيذ…',
            'رب الأسرة',
            'صفوف محددة للتحديث',
            'عدد الأفراد',
            'عضو في أسرة',
            'عنوان خاص',
            'لا توجد نتائج مطابقة.',
            'متصلًا بالجهاز.',
            'مرجع الأسرة',
            'مستفيد جديد',
            'هل أنت متأكد؟',
            'يمكن تسجيل ٦٠ فردًا في عملية واحدة.',
        ];

        return array_combine($keys, array_map([self::class, 'display'], $keys));
    }

    public static function javascript(string $text): string
    {
        return substr(json_encode(self::display($text), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR), 1, -1);
    }
}
