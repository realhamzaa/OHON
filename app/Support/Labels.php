<?php

namespace App\Support;

/** Arabic, human-readable labels for internal codes. Unknown codes are returned as they are. */
class Labels
{
    public const ENTITLEMENT = ['open' => 'مفتوح', 'partial' => 'مسلَّم جزئياً', 'complete' => 'مكتمل', 'closed' => 'مغلق'];
    public const CAMPAIGN = ['draft' => 'مسودة', 'preparing' => 'قيد التحضير', 'approved' => 'معتمدة', 'active' => 'نشطة', 'closed' => 'مغلقة', 'cancelled' => 'ملغاة'];
    public const MOVEMENT = ['receipt' => 'استلام', 'issue' => 'صرف', 'transfer_in' => 'تحويل وارد', 'transfer_out' => 'تحويل صادر', 'adjustment' => 'تسوية', 'damaged' => 'تالف', 'expired' => 'منتهي', 'write_off' => 'إخراج / إتلاف', 'reservation' => 'حجز'];
    public const BATCH = ['ok' => 'سليم', 'damaged' => 'تالف', 'expired' => 'منتهي'];
    public const IMPORT_TYPE = ['beneficiaries' => 'مستفيدون', 'list' => 'قائمة'];
    public const IMPORT_STATUS = ['preview' => 'معاينة', 'confirmed' => 'منفّذ', 'cancelled' => 'ملغى'];
    public const FIELDS = ['full_name' => 'الاسم الكامل', 'national_id' => 'رقم الهوية', 'phone' => 'الهاتف', 'gender' => 'الجنس', 'date_of_birth' => 'تاريخ الميلاد', 'is_active' => 'فعّال'];

    public static function get(array $map, ?string $code): string
    {
        return $map[(string) $code] ?? (string) $code;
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
            return $v ? 'نعم' : 'لا';
        }
        if ($field === 'gender') {
            return ['male' => 'ذكر', 'female' => 'أنثى'][(string) $v] ?? (string) $v;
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

        return $out;
    }
}
