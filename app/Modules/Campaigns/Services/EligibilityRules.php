<?php

namespace App\Modules\Campaigns\Services;

use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Services\HouseholdService;
use App\Modules\Distribution\Services\AssistanceHistory;
use App\Support\Labels;
use App\Support\OperationalDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EligibilityRules
{
    public const FIELDS = [
        'gender' => 'الجنس', 'age' => 'العمر', 'birth' => 'تاريخ الميلاد', 'marital' => 'الحالة الاجتماعية',
        'area' => 'الموقع الجغرافي', 'household_size' => 'عدد أفراد الأسرة', 'children' => 'عدد الأبناء',
        'dependents' => 'عدد القاصرين', 'head' => 'رب الأسرة', 'has_household' => 'ضمن أسرة', 'active' => 'حالة المستفيد',
        'registered' => 'تاريخ التسجيل', 'previous_type' => 'نوع المساعدة السابقة', 'previous_campaign' => 'حملة سابقة',
        'previous_count' => 'عدد التسليمات السابقة', 'previous_quantity' => 'كمية المساعدة السابقة', 'last_assistance' => 'تاريخ آخر مساعدة',
    ];

    private const TYPES = [
        'gender' => 'gender', 'age' => 'integer', 'birth' => 'date', 'marital' => 'marital', 'area' => 'area',
        'household_size' => 'integer', 'children' => 'integer', 'dependents' => 'integer', 'head' => 'bool', 'has_household' => 'bool', 'active' => 'bool',
        'registered' => 'date', 'previous_type' => 'aid', 'previous_campaign' => 'campaign', 'previous_count' => 'integer', 'previous_quantity' => 'decimal', 'last_assistance' => 'date',
    ];

    public function fromJson(string $organization, string $json): array
    {
        try {
            $tree = json_decode($json, true, 10, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $this->invalid();
        }
        $count = 0;

        return $this->normalize($organization, $tree, 0, $count);
    }

    private function normalize(string $org, mixed $node, int $depth, int &$count): array
    {
        if (! is_array($node) || ++$count > 45 || $depth > 3) {
            $this->invalid();
        }
        if (array_key_exists('rules', $node)) {
            if (! is_array($node['rules']) || ! $node['rules'] || ! in_array($node['match'] ?? '', ['all', 'any'], true)) {
                $this->invalid();
            }
            $children = [];
            foreach ($node['rules'] as $rule) {
                $children[] = $this->normalize($org, $rule, $depth + 1, $count);
            }
            if ($node['match'] === 'all') {
                $this->checkRanges($children);
            }

            return ['match' => $node['match'], 'rules' => $children];
        }
        $field = $node['field'] ?? null;
        $op = $node['op'] ?? null;
        $type = is_string($field) ? (self::TYPES[$field] ?? null) : null;
        $value = $node['value'] ?? null;
        if ($type === null || ! in_array($op, ['eq', 'ne', 'gte', 'lte'], true) || ! is_scalar($value) || trim((string) $value) === '') {
            $this->invalid();
        }
        if (! in_array($type, ['integer', 'decimal', 'date'], true) && ! in_array($op, ['eq', 'ne'], true)) {
            $this->invalid();
        }
        $table = match ($type) {
            'area' => 'areas','aid' => 'aid_types','campaign' => 'campaigns',default => null
        };
        $valid = match ($type) {
            'bool' => in_array((string) $value, ['0', '1'], true),
            'gender' => in_array($value, ['male', 'female'], true),
            'marital' => isset(Labels::MARITAL[$value]),
            'integer' => preg_match('/^[0-9]{1,6}$/D', (string) $value) && ($field !== 'age' || (int) $value <= 125),
            'decimal' => preg_match('/^[0-9]{1,9}(\.[0-9]{1,2})?$/D', (string) $value),
            'date' => $this->date((string) $value),
            default => Str::isUuid((string) $value) && DB::table($table)->where('organization_id', $org)->where('id', $value)->exists(),
        };
        if (! $valid) {
            $this->invalid();
        }
        $normalized = ['field' => $field, 'op' => $op, 'value' => match ($type) {
            'integer','bool' => (int) $value,'decimal' => (float) $value,default => (string) $value
        }];
        if (str_starts_with($field, 'previous_') || $field === 'last_assistance') {
            $window = $node['window_days'] ?? null;
            if ($window !== null && $window !== '') {
                if (! preg_match('/^[0-9]{1,5}$/D', (string) $window) || (int) $window < 1 || (int) $window > 36500) {
                    $this->invalid();
                }
                $normalized['window_days'] = (int) $window;
            }
            foreach (['aid_type_id' => 'aid_types', 'campaign_id' => 'campaigns'] as $key => $reference) {
                if (! empty($node[$key])) {
                    if (! is_string($node[$key]) || ! Str::isUuid($node[$key]) ||
                        ! DB::table($reference)->where('organization_id', $org)->where('id', $node[$key])->exists()) {
                        $this->invalid();
                    }
                    $normalized[$key] = $node[$key];
                }
            }
        }

        return $normalized;
    }

    private function checkRanges(array $rules): void
    {
        $seen = [];
        foreach ($rules as $rule) {
            $field = $rule['field'] ?? null;
            if (! $field || isset($rule['window_days'],$rule['aid_type_id']) || str_starts_with($field, 'previous_') || $field === 'last_assistance') {
                continue;
            }
            $seen[$field][$rule['op']][] = $rule['value'];
        }
        foreach ($seen as $set) {
            $eq = array_unique($set['eq'] ?? []);
            $low = isset($set['gte']) ? max($set['gte']) : null;
            $high = isset($set['lte']) ? min($set['lte']) : null;
            if (count($eq) > 1 || ($low !== null && $high !== null && $low > $high)
                || ($eq && (($low !== null && reset($eq) < $low) || ($high !== null && reset($eq) > $high)
                    || in_array(reset($eq), $set['ne'] ?? [], true)))) {
                throw ValidationException::withMessages(['rule_tree' => __('مجموعة الشروط تحتوي على قيم متعارضة.')]);
            }
        }
    }

    private function date(string $value): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4));
    }

    public function evaluate(Beneficiary $person, array $tree, ?string $ignoreReceipt = null): array
    {
        $member = $person->currentMembership()->first();
        $family = $member?->household;
        $today = CarbonImmutable::today(OperationalDate::timezone());
        $context = ['member' => $member, 'family' => $family, 'today' => $today, 'ignore_receipt' => $ignoreReceipt];

        return $this->check($person, $tree, $context);
    }

    private function check(Beneficiary $person, array $node, array $context): array
    {
        if (isset($node['rules'])) {
            $results = array_map(fn ($child) => $this->check($person, $child, $context), $node['rules']);
            $matches = array_column($results, 'matches');

            return ['matches' => $node['match'] === 'all' ? ! in_array(false, $matches, true) : in_array(true, $matches, true),
                'match' => $node['match'], 'checks' => $results];
        }
        $actual = $this->value($person, $node, $context);
        $target = $node['value'];
        $matches = match ($node['op']) {
            'eq' => $actual !== null && $actual == $target,
            'ne' => $actual !== null && $actual != $target,
            'gte' => $actual !== null && $actual >= $target,
            'lte' => $actual !== null && $actual <= $target,
        };
        if (in_array($node['field'], ['area', 'previous_type', 'previous_campaign'], true)) {
            $matches = $actual !== null && ($node['op'] === 'eq' ? $actual === true : $actual === false);
        }

        return ['matches' => $matches, 'field' => $node['field'], 'op' => $node['op'], 'expected' => $target, 'actual' => $actual];
    }

    private function value(Beneficiary $person, array $rule, array $context): mixed
    {
        $family = $context['family'];
        $today = $context['today'];
        $field = $rule['field'];

        return match ($field) {
            'gender' => $person->gender,
            'marital' => $person->marital_status,
            'birth' => $person->date_of_birth?->toDateString(),
            'age' => $person->date_of_birth ? (int) $person->date_of_birth->diffInYears($today) : null,
            'registered' => $person->created_at?->toDateString(),
            'active' => (int) $person->is_active,
            'head' => (int) ($context['member']?->is_head ?? false),
            'has_household' => (int) ($family !== null),
            'household_size' => $family ? $family->currentMembers()->count() + $family->currentResidents()->count() : 1,
            'children' => $family ? $family->currentMembers()->whereIn('relationship', ['son', 'daughter', 'ابن', 'ابنة'])->count()
                + $family->currentResidents()->whereIn('relationship', ['son', 'daughter'])->count() : 0,
            'dependents' => $family ? $family->currentMembers()->whereHas('beneficiary', fn ($q) => $q->where('date_of_birth', '>', $today->subYears(18)->toDateString()))->count()
                + $family->currentResidents()->where('date_of_birth', '>', $today->subYears(18)->toDateString())->count() : 0,
            'area' => $this->inArea($person, $rule['value']),
            default => $this->previous($person, $rule, $context),
        };
    }

    private function inArea(Beneficiary $person, string $selection): ?bool
    {
        $id = app(HouseholdService::class)->effectiveAddress($person)['area_id'] ?? null;

        return $id ? app(EligibilityService::class)->areaWithin($id, [$selection]) : null;
    }

    private function previous(Beneficiary $person, array $rule, array $context): mixed
    {
        $query = (new AssistanceHistory)->forPerson($person->organization_id, $person->id)
            ->when($context['ignore_receipt'], fn ($q) => $q->where('r.id', '!=', $context['ignore_receipt']))
            ->when(isset($rule['window_days']), fn ($q) => $q->where('r.created_at', '>=', $context['today']->subDays($rule['window_days'])->utc()))
            ->when(isset($rule['aid_type_id']), fn ($q) => $q->where('item.aid_type_id', $rule['aid_type_id']))
            ->when(isset($rule['campaign_id']), fn ($q) => $q->where('r.campaign_id', $rule['campaign_id']));

        return match ($rule['field']) {
            'previous_type' => $query->where('item.aid_type_id', $rule['value'])->exists(),
            'previous_campaign' => $query->where('r.campaign_id', $rule['value'])->exists(),
            'previous_count' => $query->distinct()->count('r.id'),
            'previous_quantity' => (float) $query->sum('d.quantity'),
            'last_assistance' => ($last = $query->max('r.created_at')) ? CarbonImmutable::parse($last,'UTC')->setTimezone(OperationalDate::timezone())->toDateString() : null,
        };
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['rule_tree' => __('تحقق من حقول وقيم شروط الاستحقاق.')]);
    }
}
