<?php

namespace App\Modules\Beneficiaries\Services;

use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Support\LocalizedText;
use Illuminate\Validation\ValidationException;

class BeneficiaryNames
{
    public const LANGUAGES = ['full_name_ar', 'full_name_en'];

    public static function legacyField(string $name): ?string
    {
        if (! preg_match('/\p{L}/u', $name)) {
            return null;
        }
        foreach (['Arabic' => 'full_name_ar', 'Latin' => 'full_name_en'] as $script => $field) {
            if (preg_match('/\p{'.$script.'}/u', $name) && ! preg_match('/\p{L}/u', preg_replace('/\p{'.$script.'}/u', '', $name))) {
                return $field;
            }
        }

        return null;
    }

    public static function changes(array $input, ?Beneficiary $existing = null): array
    {
        $names = array_intersect_key($input, array_flip(self::LANGUAGES));
        foreach ($names as $field => $value) {
            $value = trim((string) $value);
            $names[$field] = $value === '' ? null : $value;
        }
        $legacy = trim((string) ($input['full_name'] ?? ''));
        if ($names === [] && $legacy !== '') {
            $field = self::legacyField($legacy);

            return ['full_name' => $legacy] + ($field ? [$field => $legacy] : []);
        }
        if ($names === [] && $existing) {
            return [];
        }

        $oldAr = $existing?->full_name_ar;
        $oldEn = $existing?->full_name_en;
        $oldName = $existing?->full_name;
        $ar = array_key_exists('full_name_ar', $names) ? $names['full_name_ar'] : $oldAr;
        $en = array_key_exists('full_name_en', $names) ? $names['full_name_en'] : $oldEn;
        $uncategorized = $oldName && $oldName !== $oldAr && $oldName !== $oldEn;
        $backup = $uncategorized ? $oldName : null;
        $primary = $oldEn && $oldName === $oldEn ? ($en ?? $ar) : ($ar ?? $en);
        $full = $backup ?? ($existing === null && $legacy !== '' ? $legacy : $primary);
        if ($full === null) {
            throw ValidationException::withMessages(['full_name_ar' => LocalizedText::display('أدخل الاسم بالعربية أو الإنجليزية.')]);
        }

        return $names + ['full_name' => $full];
    }
}
