<?php

namespace App\Modules\Beneficiaries\Services;

use Illuminate\Validation\ValidationException;

class FamilyRelationships
{
    public const LABELS = [
        'head'=>['رب الأسرة','Head of household'], 'husband'=>['زوج','Husband'], 'wife'=>['زوجة','Wife'],
        'son'=>['ابن','Son'], 'daughter'=>['ابنة','Daughter'], 'father'=>['أب','Father'], 'mother'=>['أم','Mother'],
        'brother'=>['أخ','Brother'], 'sister'=>['أخت','Sister'], 'grandfather'=>['جد','Grandfather'],
        'grandmother'=>['جدة','Grandmother'], 'grandson'=>['حفيد','Grandson'], 'granddaughter'=>['حفيدة','Granddaughter'],
        'other'=>['قريب آخر','Other relative'],
    ];

    public static function label(?string $value): string
    {
        return self::LABELS[$value][app()->isLocale('en') ? 1 : 0] ?? (string) $value;
    }

    public static function options(): array
    {
        return array_combine(array_keys(self::LABELS), array_map(self::label(...), array_keys(self::LABELS)));
    }

    public static function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        foreach (self::LABELS as $key => [$ar,$en]) {
            if ($value === $key || $value === $ar || mb_strtolower($value) === mb_strtolower($en)) {
                return $key;
            }
        }
        throw ValidationException::withMessages(['relationship'=>__('اختر صلة قرابة من القائمة.')]);
    }

    public static function validateGender(?string $relationship, ?string $gender): void
    {
        $female = ['wife','daughter','mother','sister','grandmother','granddaughter'];
        $male = ['husband','son','father','brother','grandfather','grandson'];
        if (($gender === 'male' && in_array($relationship, $female, true))
            || ($gender === 'female' && in_array($relationship, $male, true))) {
            throw ValidationException::withMessages(['relationship'=>__('صلة القرابة المختارة لا تتوافق مع الجنس.')]);
        }
    }
}
