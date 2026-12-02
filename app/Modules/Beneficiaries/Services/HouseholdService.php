<?php

namespace App\Modules\Beneficiaries\Services;

use App\Models\User;
use App\Modules\Access\Services\AccessService;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Beneficiaries\Models\HouseholdAddress;
use App\Modules\Beneficiaries\Models\HouseholdMember;
use App\Modules\Geo\Models\Area;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class HouseholdService
{
    public function __construct(private AccessService $audit = new AccessService()) {}

    public function create(string $organizationId, string $code): Household
    {
        return Household::create(['organization_id' => $organizationId, 'code' => $code]);
    }

    private function sameOrg(string $orgId, ...$models): void
    {
        foreach ($models as $m) {
            if ($m !== null && $m->organization_id !== $orgId) {
                throw new InvalidArgumentException('Records belong to different organizations.');
            }
        }
    }

    /** Add a beneficiary who is not in any household yet. */
    public function addMember(Household $h, Beneficiary $b, bool $head = false, ?string $relationship = null, ?User $actor = null): HouseholdMember
    {
        $this->sameOrg($h->organization_id, $b);

        return DB::transaction(function () use ($h, $b, $head, $relationship, $actor) {
            if (HouseholdMember::where('beneficiary_id', $b->id)->whereNull('left_at')->lockForUpdate()->exists()) {
                throw new InvalidArgumentException('Beneficiary already belongs to a household. Use transfer.');
            }
            if ($head) {
                $this->clearHead($h);
            }
            $m = HouseholdMember::create([
                'organization_id' => $h->organization_id,
                'household_id' => $h->id,
                'beneficiary_id' => $b->id,
                'relationship' => $relationship,
                'is_head' => $head,
                'joined_at' => now(),
            ]);
            $this->audit->audit($actor, $h->organization_id, 'household.member_added', 'Household', $h->id, null, ['beneficiary_id' => $b->id]);

            return $m;
        });
    }

    /** Move a beneficiary to another household. The old membership is closed, not deleted. */
    public function transfer(Beneficiary $b, Household $to, ?User $actor = null): HouseholdMember
    {
        $this->sameOrg($to->organization_id, $b);

        return DB::transaction(function () use ($b, $to, $actor) {
            $current = HouseholdMember::where('beneficiary_id', $b->id)->whereNull('left_at')->lockForUpdate()->first();
            if ($current && $current->household_id === $to->id) {
                return $current;
            }
            $from = $current?->household_id;
            $current?->update(['left_at' => now(), 'is_head' => false]);

            $m = HouseholdMember::create([
                'organization_id' => $to->organization_id,
                'household_id' => $to->id,
                'beneficiary_id' => $b->id,
                'is_head' => false,
                'joined_at' => now(),
            ]);
            $this->audit->audit($actor, $to->organization_id, 'household.member_transferred', 'Beneficiary', $b->id, ['household_id' => $from], ['household_id' => $to->id]);

            return $m;
        });
    }

    public function removeMember(Beneficiary $b, ?User $actor = null): void
    {
        DB::transaction(function () use ($b, $actor) {
            $m = HouseholdMember::where('beneficiary_id', $b->id)->whereNull('left_at')->lockForUpdate()->first();
            if ($m) {
                $m->update(['left_at' => now(), 'is_head' => false]);
                $this->audit->audit($actor, $b->organization_id, 'household.member_removed', 'Beneficiary', $b->id, ['household_id' => $m->household_id], null);
            }
        });
    }

    public function setHead(Household $h, Beneficiary $b, ?User $actor = null): void
    {
        DB::transaction(function () use ($h, $b, $actor) {
            $m = HouseholdMember::where('household_id', $h->id)->where('beneficiary_id', $b->id)->whereNull('left_at')->lockForUpdate()->first();
            if (! $m) {
                throw new InvalidArgumentException('Beneficiary is not a current member of this household.');
            }
            $this->clearHead($h);
            $m->update(['is_head' => true]);
            $this->audit->audit($actor, $h->organization_id, 'household.head_set', 'Household', $h->id, null, ['beneficiary_id' => $b->id]);
        });
    }

    private function clearHead(Household $h): void
    {
        HouseholdMember::where('household_id', $h->id)->whereNull('left_at')->where('is_head', true)->update(['is_head' => false]);
    }

    /** Close the current address (kept as history) and open a new one. */
    public function changeAddress(Household $h, ?Area $area, ?string $line, ?User $actor = null): HouseholdAddress
    {
        $this->sameOrg($h->organization_id, $area);

        return DB::transaction(function () use ($h, $area, $line, $actor) {
            $old = HouseholdAddress::where('household_id', $h->id)->whereNull('valid_to')->lockForUpdate()->first();
            $old?->update(['valid_to' => now()]);
            $new = HouseholdAddress::create([
                'organization_id' => $h->organization_id,
                'household_id' => $h->id,
                'area_id' => $area?->id,
                'address_line' => $line,
                'valid_from' => now(),
            ]);
            $this->audit->audit($actor, $h->organization_id, 'household.address_changed', 'Household', $h->id, $old?->only(['area_id', 'address_line']), $new->only(['area_id', 'address_line']));

            return $new;
        });
    }

    public function setOverride(Beneficiary $b, ?Area $area, ?string $line): void
    {
        $this->sameOrg($b->organization_id, $area);
        $b->update(['override_area_id' => $area?->id, 'override_address_line' => $line]);
    }

    /** Address a beneficiary currently uses: own override, else the household's current address. */
    public function effectiveAddress(Beneficiary $b): ?array
    {
        if ($b->override_area_id !== null || $b->override_address_line !== null) {
            return ['area_id' => $b->override_area_id, 'address_line' => $b->override_address_line, 'source' => 'override'];
        }
        $m = HouseholdMember::where('beneficiary_id', $b->id)->whereNull('left_at')->first();
        if (! $m) {
            return null;
        }
        $a = HouseholdAddress::where('household_id', $m->household_id)->whereNull('valid_to')->first();

        return $a ? ['area_id' => $a->area_id, 'address_line' => $a->address_line, 'source' => 'household'] : null;
    }
}
