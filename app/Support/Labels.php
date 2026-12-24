<?php

namespace App\Support;

/** Arabic, human-readable labels for internal codes. Unknown codes are returned as they are. */
class Labels
{
    public const FORM_FIELDS = ['text'=>'نص قصير','textarea'=>'نص طويل','number'=>'رقم','date'=>'تاريخ','phone'=>'الهاتف','national_id'=>'رقم الهوية','select'=>'قائمة منسدلة','radio'=>'اختيار واحد','multi'=>'اختيارات متعددة','boolean'=>'نعم أو لا','beneficiary'=>'بحث عن مستفيد بالهوية','geography'=>'الموقع الجغرافي'];
    public const FORM_STATES = ['draft'=>'مسودة','published'=>'منشور','paused'=>'متوقف مؤقتًا','closed'=>'مغلق','archived'=>'مؤرشف'];
    public const FORM_ACTIONS = ['published'=>'نشر','paused'=>'إيقاف مؤقت','closed'=>'إغلاق','archived'=>'أرشفة'];
    public const FORM_REVIEWS = ['pending'=>'بانتظار المراجعة','approved'=>'موافقة','rejected'=>'مرفوض'];
    public const INCIDENT_STATES = ['new'=>'جديد','under_review'=>'قيد المراجعة','in_progress'=>'قيد المعالجة','resolved'=>'تم الحل','rejected'=>'مرفوض','closed'=>'مغلق'];
    public const INCIDENT_PRIORITY = ['low'=>'منخفضة','normal'=>'عادية','high'=>'مرتفعة','urgent'=>'عاجلة'];
    public const INCIDENT_CATEGORIES = ['duplicate'=>'تكرار مستفيد','beneficiary'=>'بيانات غير صحيحة','documents'=>'وثائق ناقصة','distribution'=>'مشكلة توزيع','inventory'=>'فرق مخزون','technical'=>'مشكلة تقنية','staff'=>'بلاغ موظف','other'=>'أخرى'];
    public const INCIDENT_EVENTS = ['created'=>'إرسال البلاغ','updated'=>'تحديث البلاغ','note'=>'ملاحظة داخلية'];
    public const MARITAL = ['single' => 'أعزب', 'married' => 'متزوج', 'divorced' => 'مطلق', 'widowed' => 'أرمل'];
    public const ENTITLEMENT = ['open' => 'مفتوح', 'partial' => 'مسلَّم جزئياً', 'complete' => 'مكتمل', 'closed' => 'مغلق'];
    public const CAMPAIGN = ['draft' => 'مسودة', 'preparing' => 'قيد التحضير', 'approved' => 'معتمدة', 'active' => 'نشطة', 'closed' => 'مغلقة', 'cancelled' => 'ملغاة'];
    public const MOVEMENT = ['receipt' => 'استلام', 'issue' => 'صرف', 'transfer_in' => 'تحويل وارد', 'transfer_out' => 'تحويل صادر', 'adjustment' => 'تسوية', 'damaged' => 'تالف', 'expired' => 'منتهي', 'write_off' => 'إخراج / إتلاف', 'reservation' => 'حجز'];
    public const BATCH = ['ok' => 'سليم', 'damaged' => 'تالف', 'expired' => 'منتهي'];
    public const IMPORT_TYPE = ['beneficiaries' => 'مستفيدون', 'list' => 'قائمة'];
    public const IMPORT_STATUS = ['preview' => 'معاينة', 'confirmed' => 'منفّذ', 'cancelled' => 'ملغى', 'queued' => 'في طابور المعالجة', 'failed' => 'تعذّرت المعالجة', 'confirming' => 'بانتظار تنفيذ الدفعة'];
    public const FIELDS = ['marital_status' => 'الحالة الاجتماعية', 'area_id' => 'المنطقة', 'landmark' => 'العنوان التفصيلي', 'full_name' => 'الاسم الكامل', 'full_name_ar' => 'الاسم بالعربية', 'full_name_en' => 'الاسم بالإنجليزية', 'national_id' => 'رقم الهوية', 'phone' => 'الهاتف', 'gender' => 'الجنس', 'date_of_birth' => 'تاريخ الميلاد', 'is_active' => 'فعّال'];

    public const ACTION = [
        'distribution.exception_approved' => 'اعتماد استثناء مساعدة سابقة',
        'distribution.delivery_cancelled' => 'إلغاء التسليم',
        'entitlement.delivery_recorded' => 'تسجيل عملية تسليم',
        'export.requested' => 'طلب تصدير ملف',
        'import.previewed' => 'معاينة ملف استيراد',
        'import.confirmed' => 'تنفيذ استيراد',
        'list.created' => 'إنشاء قائمة محفوظة',
        'document.issued' => 'إصدار وثيقة رسمية',
        'stock.receipt' => 'استلام مخزون',
        'stock.issue' => 'صرف مخزون',
        'beneficiary.created' => 'إضافة مستفيد',
        'beneficiary.updated' => 'تحديث بيانات المستفيد',
        'user.created' => 'إنشاء موظف', 'membership.added' => 'إضافة موظف إلى المركز', 'membership.role_changed' => 'تغيير دور موظف',
        'membership.deactivated' => 'إيقاف موظف في المركز', 'membership.reactivated' => 'تفعيل موظف في المركز',
        'user.password_reset' => 'تعيين كلمة مرور مؤقتة', 'center.settings_updated' => 'تعديل إعدادات المركز',
    ];

    /** Arabic text for an audit action code (unknown codes are shown as stored). */
    public static function action(string $code): string
    {
        return LocalizedText::display(self::ACTION[$code] ?? $code);
    }

    public static function get(array $map, ?string $code): string
    {
        return LocalizedText::display($map[(string) $code] ?? (string) $code);
    }

    /** 500.00 => "500", 2.50 => "2.5" */
    public static function qty($v): string
    {
        $s = rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');

        return $s === '' ? '0' : $s;
    }

    public static function value(string $field, $v): string
    {
        if (is_bool($v) || $field === 'is_active') {
            return LocalizedText::display($v ? 'نعم' : 'لا');
        }
        if ($field === 'gender') {
            return self::get(['male' => 'ذكر', 'female' => 'أنثى'], (string) $v);
        }

        return (string) $v;
    }

    /**
     * Eligibility rules as readable Arabic lines.
     * @param array|null $rules  area_ids, min_household_size, max_household_size, requires_household
     * @param array $areaNames   area id => name
     * @return string[]
     */
    public static function rules(?array $rules, array $areaNames): array
    {
        if (! $rules) {
            return [];
        }
        $out = [];
        if (! empty($rules['area_ids'])) {
            $names = array_map(fn ($id) => $areaNames[$id] ?? 'منطقة محذوفة', (array) $rules['area_ids']);
            $out[] = 'المناطق: ' . implode('، ', $names);
        }
        $min = $rules['min_household_size'] ?? null;
        $max = $rules['max_household_size'] ?? null;
        if ($min && $max) {
            $out[] = "حجم الأسرة من {$min} إلى {$max}";
        } elseif ($min) {
            $out[] = "حجم الأسرة {$min} أو أكثر";
        } elseif ($max) {
            $out[] = "حجم الأسرة حتى {$max}";
        }
        if (! empty($rules['requires_household'])) {
            $out[] = 'للمستفيدين ضمن أسرة فقط';
        }

        return array_map([LocalizedText::class, 'display'], $out);
    }
}
