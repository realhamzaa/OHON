<?php

namespace App\Modules\Campaigns\Services;

use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Models\HouseholdMember;
use App\Modules\Beneficiaries\Services\HouseholdService;
use App\Modules\Geo\Models\Area;

/**
 * Rules (all optional, all must pass): area_ids (the beneficiary's current area or any
 * descendant), min_household_size, max_household_size, requires_household, is_active.
 */
class EligibilityService
{
    public function __construct(private HouseholdService $households = new HouseholdService()) {}

    public function householdSize(Beneficiary $b): ?int
    {
        $m = HouseholdMember::where('beneficiary_id', $b->id)->whereNull('left_at')->first();

        return $m ? $m->household->currentMembers()->count() + $m->household->currentResidents()->count() : null;
    }

    public function isEligible(Beneficiary $b, ?array $rules): bool
    {
        return $this->decision($b, $rules)['matches'];
    }

    public function decision(Beneficiary $b, ?array $rules): array
    {
        $rules = $rules ?? [];
        $failure = $this->basicFailure($b,$rules);
        if ($failure !== null) {
            return ['matches'=>false,'reason'=>$failure];
        }
        $tree = isset($rules['tree']) ? app(EligibilityRules::class)->evaluate($b,$rules['tree']) : null;

        return ['matches'=>$tree['matches'] ?? true,'reason'=>$tree === null ? 'basic_rules_passed' : 'rule_tree',
            'checks'=>$tree ? $this->withoutPersonalValues($tree) : null];
    }

    private function withoutPersonalValues(array $result): array
    {
        unset($result['actual'], $result['expected']);
        if (isset($result['checks'])) {
            $result['checks'] = array_map($this->withoutPersonalValues(...),$result['checks']);
        }

        return $result;
    }

    private function basicFailure(Beneficiary $b, array $rules): ?string
    {
        if (!$b->is_active) {
            return 'inactive';
        }
        $size = $this->householdSize($b);

        if (($rules['requires_household'] ?? false) && $size === null) {
            return 'requires_household';
        }
        if (isset($rules['min_household_size']) && ($size ?? 1) < $rules['min_household_size']) {
            return 'below_household_size';
        }
        if (isset($rules['max_household_size']) && ($size ?? 1) > $rules['max_household_size']) {
            return 'above_household_size';
        }
        if (! empty($rules['area_ids'])) {
            $addr = $this->households->effectiveAddress($b);
            if (! $addr || ! $addr['area_id'] || ! $this->areaWithin($addr['area_id'], $rules['area_ids'])) {
                return 'outside_target_area';
            }
        }

        return null;
    }

    /** True if $areaId equals one of $allowed or is a descendant of one. */
    public function areaWithin(string $areaId, array $allowed): bool
    {
        $area = Area::find($areaId);
        if ($area && in_array($area->id, $allowed, true)) {
            return true;
        }
        for ($a = $area?->mergedInto ?? $area; $a !== null; $a = $a->parent_id ? Area::find($a->parent_id) : null) {
            if (in_array($a->id, $allowed, true)) {
                return true;
            }
        }

        return false;
    }
}
