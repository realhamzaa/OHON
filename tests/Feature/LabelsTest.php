<?php

namespace Tests\Feature;

use App\Support\Labels;
use Tests\TestCase;

class LabelsTest extends TestCase
{
    public function test_rules_are_readable_arabic_not_json(): void
    {
        $lines = Labels::rules(['area_ids' => ['a1', 'gone'], 'min_household_size' => 5, 'max_household_size' => 10, 'requires_household' => true], ['a1' => 'الرمال']);
        $this->assertSame(['المناطق: الرمال، منطقة محذوفة', 'حجم الأسرة من 5 إلى 10', 'للمستفيدين ضمن أسرة فقط'], $lines);
        $this->assertSame([], Labels::rules(null, []));
        $this->assertSame(['حجم الأسرة 3 أو أكثر'], Labels::rules(['min_household_size' => 3], []));
    }

    public function test_quantities_and_codes(): void
    {
        $this->assertSame('500', Labels::qty('500.00'));
        $this->assertSame('2.5', Labels::qty(2.5));
        $this->assertSame('0', Labels::qty('0.00'));
        $this->assertSame('مفتوح', Labels::get(Labels::ENTITLEMENT, 'open'));
        $this->assertSame('unknown_code', Labels::get(Labels::ENTITLEMENT, 'unknown_code'));
        $this->assertSame('ذكر', Labels::value('gender', 'male'));
        $this->assertSame('نعم', Labels::value('is_active', true));
    }
}
