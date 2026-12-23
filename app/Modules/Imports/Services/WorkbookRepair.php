<?php

namespace App\Modules\Imports\Services;

use App\Modules\Beneficiaries\Services\BeneficiaryNames;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Beneficiaries\Services\IntakePolicy;
use App\Support\OperationalDate;
use DateTimeImmutable;

class WorkbookRepair
{
    public const EDITABLE = ['national_id', 'full_name', ...BeneficiaryNames::LANGUAGES, 'date_of_birth',
        'phone', 'gender', 'marital_status', 'city', 'neighborhood', 'area', 'landmark',
        'wife_national_id', 'father_national_id', 'mother_national_id'];

    public static function normalize(array $input, ?string $dateOrder = null): array
    {
        $row = $input;
        $changes = [];
        $issues = [];
        foreach (['national_id', ...array_keys(FamilyWorkbook::RELATIONS)] as $field) {
            $raw = (string) ($input[$field] ?? '');
            if ($raw === '') {
                continue;
            }
            $kind = $input['_cell_types'][$field] ?? null;
            if ($kind === 'number') {
                // Excel preserves at most 15 significant decimal digits.
                if (!preg_match('/^[0-9]{1,15}$/D', $raw)) {
                    $issues[$field] = ['original'=>$raw, 'reason'=>'استرجع رقم الهوية من المصدر الأصلي؛ الخلية الرقمية قد تكون فقدت الدقة.'];
                    continue;
                }
                if (strlen($raw) > IntakePolicy::IDENTITY_DIGITS) {
                    $issues[$field] = ['original'=>$raw, 'reason'=>IntakePolicy::IDENTITY_MESSAGE];
                    continue;
                }
                $value = str_pad($raw, IntakePolicy::IDENTITY_DIGITS, '0', STR_PAD_LEFT);
                $row[$field] = $value;
                $changes[$field] = ['original'=>$raw, 'proposed'=>$value, 'reason'=>$value !== $raw
                    ? 'أُكملت الأصفار حسب عدد خانات الهوية المعتمد.' : 'قُرئت الهوية الرقمية كنص.'];
                continue;
            }
            if (preg_match('/^[+-]?(?:[0-9]+[.,][0-9]+[eE][+-]?[0-9]+|[0-9]+[eE][+-][0-9]+)$/D', $raw)
                || in_array($kind, ['date','invalid'], true)) {
                $issues[$field] = ['original'=>$raw, 'reason'=>'اكتب رقم الهوية الكامل كما هو في المصدر الأصلي.'];
                continue;
            }
            $normalized = BeneficiaryService::normalizeNationalId($raw);
            $digits = strtr($normalized, array_combine(preg_split('//u', '٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY), str_split('01234567890123456789')));
            if (preg_match('/^[0-9]+(?:[,،٬][0-9]+)*$/D', $digits)) {
                $normalized = str_replace([',','،','٬'], '', $digits);
            }
            if (!preg_match(IntakePolicy::IDENTITY_REGEX, $normalized)) {
                $issues[$field] = ['original'=>$raw, 'reason'=>IntakePolicy::IDENTITY_MESSAGE];
                continue;
            }
            if ($normalized !== $raw) {
                $row[$field] = $normalized;
                $changes[$field] = ['original'=>$raw, 'proposed'=>$normalized, 'reason'=>'وُحّد تنسيق رقم الهوية.'];
            }
        }
        foreach (['full_name', ...BeneficiaryNames::LANGUAGES] as $field) {
            $raw = (string) ($input[$field] ?? '');
            $normalized = trim(preg_replace('/[\p{Z}\s]+/u', ' ', $raw));
            if ($normalized !== $raw) {
                $row[$field] = $normalized;
                $changes[$field] = ['original'=>$raw, 'proposed'=>$normalized, 'reason'=>'وُحّدت المسافات في الاسم.'];
            }
        }

        $raw = (string) ($input['date_of_birth'] ?? '');
        if ($raw !== '') {
            $kind = $input['_cell_types']['date_of_birth'] ?? null;
            $choices = self::dates($raw, $kind === 'number', !empty($input['_date_1904']));
            $options = array_values(array_unique($choices));
            $value = count($options) === 1 ? $options[0] : ($choices[$dateOrder] ?? null);
            if ($value && $value <= OperationalDate::today()) {
                $row['date_of_birth'] = $value;
                if ($value !== $raw || $kind === 'date') {
                    $changes['date_of_birth'] = ['original'=>$raw, 'proposed'=>$value, 'reason'=>$kind === 'date'
                        ? 'قُرئ تاريخ Excel المعرّف كتاريخ.' : 'وُحّد التاريخ إلى صيغة السنة والشهر واليوم.'];
                }
            } else {
                $issues['date_of_birth'] = ['original'=>$raw, 'options'=>array_values(array_filter($options, static fn ($option) => $option <= OperationalDate::today())),
                    'reason'=>count($options) > 1 && !$dateOrder
                        ? 'اختر التاريخ المقصود؛ ترتيب اليوم والشهر ملتبس.' : 'راجع تاريخ الميلاد؛ القيمة غير صالحة أو مستقبلية.'];
            }
        }

        return [$row, $changes, $issues];
    }

    private static function dates(string $raw, bool $numericCell, bool $epoch1904): array
    {
        if ($numericCell && preg_match('/^[0-9]{1,7}$/D', $raw)) {
            $days = (int) $raw;
            if ($days > 2957003 || (!$epoch1904 && ($days === 60 || $days === 0))) {
                return [];
            }
            $base = new DateTimeImmutable($epoch1904 ? '1904-01-01' : ($days < 60 ? '1899-12-31' : '1899-12-30'));

            return [$base->modify('+'.$days.' days')->format('Y-m-d')];
        }
        if (preg_match('/^([0-9]{4})[-\/.]([0-9]{1,2})[-\/.]([0-9]{1,2})$/D', $raw, $parts)) {
            $date = self::date((int) $parts[1], (int) $parts[2], (int) $parts[3]);
            return $date ? [$date] : [];
        }
        if (preg_match('/^([0-9]{1,2})[-\/.]([0-9]{1,2})[-\/.]([0-9]{4})$/D', $raw, $parts)) {
            return array_filter([
                'dmy'=>self::date((int) $parts[3], (int) $parts[2], (int) $parts[1]),
                'mdy'=>self::date((int) $parts[3], (int) $parts[1], (int) $parts[2]),
            ]);
        }

        return [];
    }

    private static function date(int $year, int $month, int $day): ?string
    {
        return checkdate($month, $day, $year) && $year >= 1900 ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }
}
