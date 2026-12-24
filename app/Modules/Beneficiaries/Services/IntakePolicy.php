<?php

namespace App\Modules\Beneficiaries\Services;

use Illuminate\Support\Facades\DB;

class IntakePolicy
{
    public const PHONE_PATTERN = '05[0-9]{8}';
    public const PHONE_REGEX = '/^'.self::PHONE_PATTERN.'$/D';
    public const PHONE_RULE = 'regex:'.self::PHONE_REGEX;
    public const PHONE_MESSAGE = 'رقم الجوال لازم يبدأ بـ 05 ويتكوّن من 10 أرقام.';

    public const IDENTITY_DIGITS = 9;
    public const IDENTITY_PATTERN = '[0-9]{'.self::IDENTITY_DIGITS.'}';
    public const IDENTITY_REGEX = '/^'.self::IDENTITY_PATTERN.'$/D';
    public const IDENTITY_RULE = 'regex:'.self::IDENTITY_REGEX;
    public const IDENTITY_MESSAGE = 'رقم الهوية لازم يتكوّن من 9 أرقام.';

    public const OPTIONAL = [
        'date_of_birth' => 'تاريخ الميلاد',
        'phone' => 'رقم الجوال',
        'marital_status' => 'الحالة الاجتماعية',
        'address_line' => 'العنوان التفصيلي',
    ];

    public function required(string $organization, bool $children = false): array
    {
        $settings = $this->settings($organization);
        $fields = array_intersect(array_keys(self::OPTIONAL), $settings['required'] ?? $settings);
        return $children ? array_intersect($fields, ['date_of_birth']) : $fields;
    }

    private function settings(string $organization): array
    {
        $stored = DB::table('organizations')->where('id', $organization)->value('intake_required_fields');

        return json_decode($stored ?? '[]', true) ?? [];
    }

    public function workbookFields(array $required): array
    {
        return array_map(static fn ($field) => $field === 'address_line' ? 'landmark' : $field, $required);
    }
}
