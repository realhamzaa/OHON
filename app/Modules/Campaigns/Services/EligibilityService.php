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

        return $m ? HouseholdMember::where('household_id', $m->household_id)->whereNull('left_at')->count() : null;
    }

    public function isEligible(Beneficiary $b, ?array $rules): bool
    {
        $rules = $rules ?? [];
        if (! $b->is_active) {
            return false;
        }
        $size = $this->householdSize($b);

        if (($rules['requires_household'] ?? false) && $size === null) {
            return false;
        }
        if (isset($rules['min_household_size']) && ($size ?? 1) < $rules['min_household_size']) {
            return false;
        }
        if (isset($rules['max_household_size']) && ($size ?? 1) > $rules['max_household_size']) {
            return false;
        }
        if (! empty($rules['area_ids'])) {
            $addr = $this->households->effectiveAddress($b);
            if (! $addr || ! $addr['area_id'] || ! $this->areaWithin($addr['area_id'], $rules['area_ids'])) {
                return false;
            }
        }

        return true;
    }

    /** True if $areaId equals one of $allowed or is a descendant of one. */
    public function areaWithin(string $areaId, array $allowed): bool
    {
        for ($a = Area::find($areaId); $a !== null; $a = $a->parent_id ? Area::find($a->parent_id) : null) {
            if (in_array($a->id, $allowed, true)) {
                return true;
            }
        }

        return false;
    }
}
