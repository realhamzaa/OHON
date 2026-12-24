<?php

namespace App\Modules\Beneficiaries\Services;

use App\Models\User;
use App\Modules\Access\Services\AccessService;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Beneficiaries\Models\HouseholdAddress;
use App\Modules\Beneficiaries\Models\HouseholdMember;
use App\Modules\Beneficiaries\Models\HouseholdResident;
use App\Modules\Geo\Models\Area;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class HouseholdService
{
    public function __construct(private AccessService $audit = new AccessService()) {}

    public function create(string $organizationId, ?string $code = null): Household
    {
        return DB::transaction(fn () => Household::create([
            'organization_id' => $organizationId,
            'code' => $code ?? app(\App\Modules\Core\Services\PublicReference::class)->next($organizationId, 'household'),
        ]));
    }

    public function forBeneficiary(Beneficiary $beneficiary, ?User $actor): Household
    {
        return DB::transaction(function () use ($beneficiary, $actor) {
            $org = $beneficiary->organization_id;
            \App\Modules\Core\Models\Organization::whereKey($org)->lockForUpdate()->firstOrFail();
            $beneficiary = Beneficiary::whereKey($beneficiary->id)->lockForUpdate()->firstOrFail();
            $membership = $beneficiary->currentMembership()->first();
            if ($membership && ! ($beneficiary->marital_status === 'married' && $this->fatherLivesIn($beneficiary, $membership->household_id))) {
                return $membership->household;
            }
            $family = $this->create($org);
            if ($membership) {
                $this->transfer($beneficiary, $family, $actor);
                $this->moveLinkedFamily($beneficiary, $membership->household_id, $family, $actor);
            } else {
                $this->addMember($family, $beneficiary, true, actor: $actor);
            }

            return $family;
        }, 3);
    }

    public function separateIfSharingFather(Beneficiary $beneficiary, ?User $actor): void
    {
        if ($beneficiary->marital_status !== 'married') {
            return;
        }
        DB::transaction(function () use ($beneficiary, $actor) {
            $org = $beneficiary->organization_id;
            \App\Modules\Core\Models\Organization::whereKey($org)->lockForUpdate()->firstOrFail();
            $beneficiary = Beneficiary::whereKey($beneficiary->id)->lockForUpdate()->firstOrFail();
            $membership = $beneficiary->currentMembership()->first();
            if ($beneficiary->marital_status !== 'married' || !$membership) {
                return;
            }
            $origin = DB::table('beneficiary_kinships as k')
                ->join('household_members as m', 'm.beneficiary_id', '=', 'k.relative_id')
                ->where('k.organization_id', $org)->where('m.organization_id', $org)
                ->where('k.beneficiary_id', $beneficiary->id)->where('k.kind', 'father')->whereNull('m.left_at')
                ->value('m.household_id');
            if ($origin === $membership->household_id) {
                $this->forBeneficiary($beneficiary, $actor);
            } elseif ($origin && $membership->is_head && $membership->household) {
                $this->moveLinkedFamily($beneficiary, $origin, $membership->household, $actor);
            }
        }, 3);
    }

    private function moveLinkedFamily(Beneficiary $parent, string $origin, Household $destination, ?User $actor): void
    {
        $edges = DB::table('beneficiary_kinships')->where('organization_id', $parent->organization_id);
        $spouse = (clone $edges)->where('beneficiary_id', $parent->id)->where('kind', 'spouse')->value('relative_id');
        $children = (clone $edges)->where('relative_id', $parent->id)->whereIn('kind', ['father','mother'])->pluck('beneficiary_id');
        $members = HouseholdMember::where('organization_id', $parent->organization_id)->where('household_id', $origin)
            ->whereNull('left_at')->where('is_head', false)->whereIn('beneficiary_id', $children->push($spouse)->filter())
            ->with('beneficiary')->orderBy('id')->get();
        foreach ($members as $member) {
            $relative = $member->beneficiary;
            if (!$relative || !$relative->is_active || ($relative->id !== $spouse && $relative->marital_status === 'married')) {
                continue;
            }
            $relationship = $relative->id === $spouse
                ? ($parent->gender === 'female' || $relative->gender === 'male' ? 'husband' : 'wife')
                : match ($relative->gender) {
                    'female' => 'daughter', 'male' => 'son', default => 'other',
                };
            $this->transfer($relative, $destination, $actor, $relationship);
        }

        $residents = HouseholdResident::where('organization_id', $parent->organization_id)->where('household_id', $origin)
            ->where('parent_beneficiary_id', $parent->id)->whereNull('left_at')->lockForUpdate()->get();
        foreach ($residents as $resident) {
            $copy = $resident->replicate();
            $resident->update(['left_at' => now()]);
            $copy->household_id = $destination->id;
            $copy->relationship = match ($resident->gender) {
                'female' => 'daughter', 'male' => 'son', default => 'other',
            };
            $copy->save();
            $this->audit->audit($actor, $destination->organization_id, 'household.resident_transferred', 'Household', $destination->id,
                ['household_id' => $origin, 'resident_id' => $resident->id], ['resident_id' => $copy->id]);
        }
    }

    private function fatherLivesIn(Beneficiary $beneficiary, string $householdId): bool
    {
        return DB::table('beneficiary_kinships as k')
            ->join('household_members as m', 'm.beneficiary_id', '=', 'k.relative_id')
            ->where('k.organization_id', $beneficiary->organization_id)->where('m.organization_id', $beneficiary->organization_id)
            ->where('k.beneficiary_id', $beneficiary->id)->where('k.kind', 'father')
            ->where('m.household_id', $householdId)->whereNull('m.left_at')->exists();
    }

    private function ensureSeparateHousehold(Beneficiary $beneficiary, Household $household): void
    {
        if ($beneficiary->marital_status === 'married' && $this->fatherLivesIn($beneficiary, $household->id)) {
            throw ValidationException::withMessages(['national_id' => 'للمستفيد المتزوج أسرة مستقلة عن أسرة الأب.']);
        }

        $marriedChildPresent = DB::table('beneficiary_kinships as k')
            ->join('household_members as m', 'm.beneficiary_id', '=', 'k.beneficiary_id')
            ->join('beneficiaries as b', 'b.id', '=', 'k.beneficiary_id')
            ->where('k.organization_id', $beneficiary->organization_id)->where('m.organization_id', $beneficiary->organization_id)
            ->where('k.relative_id', $beneficiary->id)->where('k.kind', 'father')->where('b.marital_status', 'married')
            ->where('m.household_id', $household->id)->whereNull('m.left_at')->exists();
        if ($marriedChildPresent) {
            throw ValidationException::withMessages(['national_id' => 'للأب أسرة مستقلة عن أسرة ابنه أو ابنته المتزوجة.']);
        }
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
            \App\Modules\Core\Models\Organization::whereKey($h->organization_id)->lockForUpdate()->firstOrFail();
            $b = Beneficiary::whereKey($b->id)->lockForUpdate()->firstOrFail();
            Household::whereKey($h->id)->lockForUpdate()->firstOrFail();
            $this->ensureSeparateHousehold($b, $h);
            if (HouseholdMember::where('beneficiary_id', $b->id)->whereNull('left_at')->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['national_id' => 'المستفيد عضو حالي في أسرة.']);
            }
            if ($head) {
                $this->clearHead($h);
            }
            $head = $head || ! $h->currentMembers()->where('is_head', true)->exists();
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
    public function transfer(Beneficiary $b, Household $to, ?User $actor = null, ?string $relationship = null): HouseholdMember
    {
        $this->sameOrg($to->organization_id, $b);

        return DB::transaction(function () use ($b, $to, $actor, $relationship) {
            \App\Modules\Core\Models\Organization::whereKey($to->organization_id)->lockForUpdate()->firstOrFail();
            $b = Beneficiary::whereKey($b->id)->lockForUpdate()->firstOrFail();
            $active = HouseholdMember::where('beneficiary_id', $b->id)->whereNull('left_at');
            $source = (clone $active)->value('household_id');
            Household::whereKey(array_values(array_filter([$source, $to->id])))->orderBy('id')->lockForUpdate()->get();
            $current = $active->first();
            if ($current && $current->household_id === $to->id) {
                return $current;
            }
            $this->ensureSeparateHousehold($b, $to);
            $from = $current?->household_id;
            if ($current) {
                $this->ensureReplacement($current);
                $current->update(['left_at' => now()]);
            }

            $m = HouseholdMember::create([
                'organization_id' => $to->organization_id,
                'household_id' => $to->id,
                'beneficiary_id' => $b->id,
                'relationship' => $relationship,
                'is_head' => ! $to->currentMembers()->where('is_head', true)->exists(),
                'joined_at' => now(),
            ]);
            $this->audit->audit($actor, $to->organization_id, 'household.member_transferred', 'Beneficiary', $b->id, ['household_id' => $from], ['household_id' => $to->id]);

            return $m;
        });
    }

    public function removeMember(Beneficiary $b, ?User $actor = null, ?string $expectedHousehold = null): void
    {
        DB::transaction(function () use ($b, $actor, $expectedHousehold) {
            Beneficiary::whereKey($b->id)->lockForUpdate()->firstOrFail();
            $active = HouseholdMember::where('beneficiary_id', $b->id)->whereNull('left_at');
            $household = (clone $active)->value('household_id');
            if ($expectedHousehold !== null && $household !== $expectedHousehold) {
                throw ValidationException::withMessages(['member' => 'تغيّرت عضوية هذا المستفيد. حدّث صفحة الأسرة.']);
            }
            if ($household) {
                Household::whereKey($household)->lockForUpdate()->firstOrFail();
                $m = $active->firstOrFail();
                $this->ensureReplacement($m);
                $m->update(['left_at' => now()]);
                $this->audit->audit($actor, $b->organization_id, 'household.member_removed', 'Beneficiary', $b->id, ['household_id' => $m->household_id], null);
            }
        });
    }

    private function ensureReplacement(HouseholdMember $membership): void
    {
        if ($membership->is_head && HouseholdMember::where('household_id', $membership->household_id)
            ->whereNull('left_at')->where('id', '!=', $membership->id)->exists()) {
            throw ValidationException::withMessages(['member' => 'عيّن ربًا آخر قبل نقل رب الأسرة أو إزالته.']);
        }
    }

    public function setHead(Household $h, Beneficiary $b, ?User $actor = null): void
    {
        DB::transaction(function () use ($h, $b, $actor) {
            Household::whereKey($h->id)->lockForUpdate()->firstOrFail();
            $m = HouseholdMember::where('household_id', $h->id)->where('beneficiary_id', $b->id)->whereNull('left_at')->lockForUpdate()->first();
            if (! $m) {
                throw new InvalidArgumentException('Beneficiary is not a current member of this household.');
            }
            if ($m->is_head) {
                return;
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
            Household::whereKey($h->id)->lockForUpdate()->firstOrFail();
            $old = HouseholdAddress::where('household_id', $h->id)->whereNull('valid_to')->first();
            $changedAt = now();
            $old?->update(['valid_to' => $changedAt]);
            $new = HouseholdAddress::create([
                'organization_id' => $h->organization_id,
                'household_id' => $h->id,
                'area_id' => $area?->id,
                'address_line' => $line,
                'valid_from' => $changedAt,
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
