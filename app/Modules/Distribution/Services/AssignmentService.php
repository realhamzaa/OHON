<?php

namespace App\Modules\Distribution\Services;

use App\Models\User;
use App\Modules\Access\Services\AccessService;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Models\HouseholdAddress;
use App\Modules\Beneficiaries\Models\HouseholdMember;
use App\Modules\Beneficiaries\Services\HouseholdService;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\Entitlement;
use App\Modules\Campaigns\Models\EntitlementItem;
use App\Modules\Core\Models\Center;
use App\Modules\Distribution\Models\AssignmentChange;
use App\Modules\Distribution\Models\DistributionAssignment;
use App\Modules\Geo\Models\Area;
use App\Modules\Geo\Services\AreaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssignmentService
{
    public function __construct(
        private AreaService $areas = new AreaService(),
        private HouseholdService $households = new HouseholdService(),
        private AccessService $access = new AccessService(),
    ) {}

    /**
     * Assign every unassigned entitlement of the campaign to the default center of its
     * current address area. Existing assignments are never touched. Returns
     * ['assigned' => n, 'unassigned' => [entitlement ids with no usable address/center]].
     */
    public function generate(Campaign $c): array
    {
        $c = Campaign::findOrFail($c->id);
        if ($c->status !== 'preparing') {
            throw ValidationException::withMessages(['status' => 'Assignments are generated while the campaign is preparing.']);
        }

        return DB::transaction(function () use ($c) {
            $assigned = 0;
            $skipped = [];
            $entitlements = Entitlement::where('campaign_id', $c->id)
                ->whereNotIn('id', DistributionAssignment::where('campaign_id', $c->id)->select('entitlement_id'))
                ->get();

            foreach ($entitlements as $e) {
                $center = $this->centerFor($e);
                if (! $center) {
                    $skipped[] = $e->id;
                    continue;
                }
                DistributionAssignment::create([
                    'organization_id' => $c->organization_id, 'campaign_id' => $c->id,
                    'entitlement_id' => $e->id, 'center_id' => $center->id, 'source' => 'auto',
                ]);
                $assigned++;
            }

            return ['assigned' => $assigned, 'unassigned' => $skipped];
        });
    }

    private function centerFor(Entitlement $e): ?Center
    {
        $areaId = null;
        if ($e->household_id) {
            $areaId = HouseholdAddress::where('household_id', $e->household_id)->whereNull('valid_to')->value('area_id');
        } elseif ($e->beneficiary_id) {
            $areaId = $this->households->effectiveAddress(Beneficiary::findOrFail($e->beneficiary_id))['area_id'] ?? null;
        }
        $area = $areaId ? Area::find($areaId) : null;

        return $area ? $this->areas->defaultCenter($area) : null;
    }

    public function hasDelivery(Entitlement $e): bool
    {
        return EntitlementItem::where('entitlement_id', $e->id)->where('delivered_quantity', '>', 0)->exists();
    }

    /**
     * Manual reassignment before delivery. Needs a reason and permission assignments.reassign;
     * after campaign approval also assignments.reassign_after_approval. Blocked once any part
     * of the entitlement was delivered. Every change is logged.
     */
    public function reassign(DistributionAssignment $a, Center $to, string $reason, ?User $actor): DistributionAssignment
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required.']);
        }
        if ($to->organization_id !== $a->organization_id) {
            throw new \InvalidArgumentException('Center belongs to another organization.');
        }

        return DB::transaction(function () use ($a, $to, $reason, $actor) {
            $a = DistributionAssignment::whereKey($a->id)->lockForUpdate()->firstOrFail();
            $e = Entitlement::whereKey($a->entitlement_id)->lockForUpdate()->firstOrFail();
            $c = Campaign::findOrFail($a->campaign_id);

            if (in_array($c->status, ['closed', 'cancelled'], true)) {
                throw ValidationException::withMessages(['campaign' => "Campaign is {$c->status}."]);
            }
            $after = in_array($c->status, ['approved', 'active'], true);
            $need = ['assignments.reassign'];
            if ($after) {
                $need[] = 'assignments.reassign_after_approval';
            }
            foreach ($need as $perm) {
                if (! $actor || ! $this->access->can($actor, $a->organization_id, $perm)) {
                    throw ValidationException::withMessages(['permission' => "Missing permission {$perm}."]);
                }
            }
            if ($this->hasDelivery($e)) {
                throw ValidationException::withMessages(['assignment' => 'Part of this entitlement was already delivered; it cannot move to another center.']);
            }
            if ($a->center_id === $to->id) {
                return $a;
            }

            $from = $a->center_id;
            $a->update(['center_id' => $to->id, 'source' => 'manual']);
            AssignmentChange::create([
                'organization_id' => $a->organization_id, 'assignment_id' => $a->id, 'from_center_id' => $from,
                'to_center_id' => $to->id, 'changed_by' => $actor->id, 'reason' => $reason, 'after_approval' => $after,
            ]);
            $this->access->audit($actor, $a->organization_id, 'assignment.reassigned', 'DistributionAssignment', $a->id, ['center_id' => $from], ['center_id' => $to->id, 'reason' => $reason]);

            return $a;
        });
    }

    /** Fixed distribution list of one center for a campaign. */
    public function listForCenter(Campaign $c, Center $center): \Illuminate\Support\Collection
    {
        return DistributionAssignment::where('campaign_id', $c->id)->where('center_id', $center->id)->get();
    }
}
