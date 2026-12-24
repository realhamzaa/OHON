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
use App\Support\OperationalDate;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssignmentService
{
    public function __construct(
        private AreaService $areas = new AreaService,
        private HouseholdService $households = new HouseholdService,
        private AccessService $access = new AccessService,
    ) {}

    /**
     * Assign every unassigned entitlement of the campaign to the default center of its
     * current address area. Existing assignments are never touched. Returns
     * ['assigned' => n, 'unassigned' => [entitlement ids with no usable address/center]].
     */
    public function generate(Campaign $c): array
    {
        return DB::transaction(function () use ($c) {
            $c = Campaign::whereKey($c->id)->lockForUpdate()->firstOrFail();
            $this->assertPreparing($c);
            $assigned = 0;
            $skipped = [];
            $entitlements = Entitlement::where('campaign_id', $c->id)
                ->whereNotIn('id', DistributionAssignment::where('campaign_id', $c->id)->select('entitlement_id'))
                ->whereIn('status', ['open', 'partial'])->where($this->deliverableTargets(...))->lazyById(500);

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

    /**
     * Assign centers by address and fill each center's selected days up to its daily limit.
     * Keep previously scheduled dates and count them against capacity.
     */
    public function schedule(Campaign $campaign, array $dates, int $dailyCapacity, User $actor, ?string $earlyDelivery = null): array
    {
        return DB::transaction(function () use ($campaign, $dates, $dailyCapacity, $actor, $earlyDelivery) {
            $campaign = Campaign::whereKey($campaign->id)->lockForUpdate()->firstOrFail();
            $this->assertPreparing($campaign);
            $dates = array_values(array_unique($dates));
            sort($dates);
            $first = $dates[0] ?? '';
            $last = $dates[count($dates) - 1] ?? '';
            if (! $dates || $first < OperationalDate::today()
                || ($campaign->starts_on && $first < $campaign->starts_on->toDateString())
                || ($campaign->ends_on && $last > $campaign->ends_on->toDateString())) {
                throw ValidationException::withMessages(['dates' => __('اختر أيام توزيع ضمن مدة الحملة، ابتداءً من اليوم.')]);
            }

            if ($dailyCapacity < 1 || $dailyCapacity > 100000) {
                throw ValidationException::withMessages(['daily_capacity' => __('السعة اليومية غير صالحة.')]);
            }
            $this->saveSchedule($campaign, $earlyDelivery ?? $campaign->earlyDeliveryPolicy(), $actor, array_fill_keys($dates, $dailyCapacity));
            $result = $this->generate($campaign);
            $assignments = DistributionAssignment::where('campaign_id', $campaign->id);
            $capacityByCenter = [];
            foreach ((clone $assignments)->whereIn('scheduled_on', $dates)
                ->selectRaw('center_id, scheduled_on, count(*) as used')->groupBy('center_id', 'scheduled_on')->get() as $row) {
                $capacityByCenter[$row->center_id][$row->getRawOriginal('scheduled_on')] = (int) $row->used;
            }
            $activeCenters = Center::where('organization_id', $campaign->organization_id)->where('is_active', true)->pluck('id')->flip();
            $waiting = (clone $assignments)->whereNull('scheduled_on')->whereIn('entitlement_id',
                Entitlement::where('campaign_id', $campaign->id)->where('status', 'open')->where($this->deliverableTargets(...))->select('id'));
            $scheduled = 0;
            $nextSlot = [];
            foreach ($waiting->lazyById(500) as $assignment) {
                $center = $assignment->center_id;
                if (! $activeCenters->has($center)) {
                    continue;
                }
                $slot = $nextSlot[$center] ?? 0;
                while (isset($dates[$slot]) && ($capacityByCenter[$center][$dates[$slot]] ?? 0) >= $dailyCapacity) {
                    $slot++;
                }
                $nextSlot[$center] = $slot;
                if (! isset($dates[$slot])) {
                    continue;
                }
                $date = $dates[$slot];
                DistributionAssignment::whereKey($assignment->id)->update(['scheduled_on' => $date]);
                $capacityByCenter[$center][$date] = ($capacityByCenter[$center][$date] ?? 0) + 1;
                $scheduled++;
            }
            $unscheduled = (clone $waiting)->count();
            $this->access->audit($actor, $campaign->organization_id, 'assignment.schedule_generated', 'Campaign', $campaign->id,
                null, ['dates' => $dates, 'capacity_per_center' => $dailyCapacity, 'scheduled' => $scheduled,
                    'without_date' => $unscheduled, 'without_center' => count($result['unassigned'])]);

            return $result + ['scheduled' => $scheduled, 'unscheduled' => $unscheduled];
        }, 3);
    }

    public function changePolicy(Campaign $campaign, string $policy, User $actor): void
    {
        DB::transaction(function () use ($campaign, $policy, $actor) {
            $locked = Campaign::whereKey($campaign->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->access->can($actor, $locked->organization_id, 'campaigns.manage'), 403);
            if (in_array($locked->status, ['approved', 'active'], true)) {
                abort_unless($this->access->can($actor, $locked->organization_id, 'assignments.reassign_after_approval'), 403);
            } else {
                $this->assertPreparing($locked);
            }
            $this->saveSchedule($locked, $policy, $actor);
        });
    }

    private function saveSchedule(Campaign $campaign, string $policy, User $actor, array $days = []): void
    {
        if (! in_array($policy, ['warn', 'block'], true)) {
            throw ValidationException::withMessages(['early_delivery' => __('اختر سياسة التسليم المبكر.')]);
        }
        $before = $campaign->distribution_schedule ?? [];
        $schedule = ['early_delivery' => $policy, 'days' => $days + ($before['days'] ?? [])];
        if ($before === $schedule) {
            return;
        }
        $campaign->distribution_schedule = $schedule;
        $campaign->save();
        $this->access->audit($actor, $campaign->organization_id, 'campaign.schedule_updated', 'Campaign', $campaign->id, $before, $schedule);
    }

    /** Called under the same campaign lock as automatic scheduling and delivery. */
    private function transferDate(Campaign $campaign, DistributionAssignment $assignment, Center $center, ?string $requested): ?string
    {
        $original = $assignment->scheduled_on?->toDateString();
        if (! $requested && ! $original) {
            return null;
        }
        $days = $campaign->distribution_schedule['days'] ?? [];
        if (! $requested && $original && ! isset($days[$original])) {
            // Older campaigns have appointments but no persisted daily capacity.
            return $original;
        }
        $used = DistributionAssignment::where('campaign_id', $campaign->id)
            ->where('center_id', $center->id)->where('id', '!=', $assignment->id)
            ->whereNotNull('scheduled_on')->selectRaw('scheduled_on, count(*) as used')
            ->groupBy('scheduled_on')->toBase()->pluck('used', 'scheduled_on');
        ksort($days);
        $candidates = $requested ? [$requested] : array_filter([$original, ...array_keys($days)]);
        foreach ($candidates as $day) {
            if ($day < OperationalDate::today() || ($campaign->starts_on && $day < $campaign->starts_on->toDateString())
                || ($campaign->ends_on && $day > $campaign->ends_on->toDateString())) {
                continue;
            }
            if (($used[$day] ?? 0) < ($days[$day] ?? 0)) {
                return $day;
            }
        }
        throw ValidationException::withMessages(['scheduled_on' => __('لا يوجد موعد متاح في المركز المحدد. بقي الحجز السابق كما هو.')]);
    }

    private function deliverableTargets($query): void
    {
        $query->whereNull('beneficiary_id')->orWhereNotIn('beneficiary_id',
            HouseholdMember::whereNull('left_at')->select('beneficiary_id'));
    }

    private function assertPreparing(Campaign $campaign): void
    {
        if ($campaign->status !== 'preparing') {
            throw ValidationException::withMessages(['status' => __('يتم توزيع المراكز أثناء مرحلة التحضير فقط.')]);
        }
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
    public function reassign(DistributionAssignment $a, Center $to, string $reason, ?User $actor, ?string $requestedDate = null): DistributionAssignment
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'السبب مطلوب.']);
        }
        if ($to->organization_id !== $a->organization_id) {
            throw new \InvalidArgumentException('Center belongs to another organization.');
        }

        return DB::transaction(function () use ($a, $to, $reason, $actor, $requestedDate) {
            $c = Campaign::whereKey($a->campaign_id)->lockForUpdate()->firstOrFail();
            $to = Center::where('organization_id', $c->organization_id)->where('is_active', true)->findOrFail($to->id);
            $a = DistributionAssignment::where('campaign_id', $c->id)->whereKey($a->id)->lockForUpdate()->firstOrFail();
            $e = Entitlement::whereKey($a->entitlement_id)->lockForUpdate()->firstOrFail();

            if (in_array($c->status, ['closed', 'cancelled'], true)) {
                throw ValidationException::withMessages(['campaign' => 'الحملة '.$c->status.' ولا يمكن تعديل التوزيع.']);
            }
            $after = in_array($c->status, ['approved', 'active'], true);
            $need = ['assignments.reassign'];
            if ($after) {
                $need[] = 'assignments.reassign_after_approval';
            }
            foreach ($need as $perm) {
                if (! $actor || ! $this->access->can($actor, $a->organization_id, $perm)) {
                    throw ValidationException::withMessages(['permission' => "لا تملك الصلاحية المطلوبة ({$perm})."]);
                }
            }
            if ($this->hasDelivery($e)) {
                throw ValidationException::withMessages(['assignment' => 'تم تسليم جزء من هذا الاستحقاق، لا يمكن نقله إلى مركز آخر.']);
            }
            if ($a->center_id === $to->id && ! $requestedDate) {
                return $a;
            }

            $from = $a->center_id;
            $previousDate = $a->scheduled_on?->toDateString();
            $newDate = $this->transferDate($c, $a, $to, $requestedDate);
            if ($a->center_id === $to->id && $previousDate === $newDate) {
                return $a;
            }
            $a->update(['center_id' => $to->id, 'source' => 'manual', 'scheduled_on' => $newDate]);
            if ($from !== $to->id) {
                AssignmentChange::create([
                    'organization_id' => $a->organization_id, 'assignment_id' => $a->id, 'from_center_id' => $from,
                    'to_center_id' => $to->id, 'changed_by' => $actor->id, 'reason' => $reason, 'after_approval' => $after,
                ]);
            }
            $this->access->audit($actor, $a->organization_id, $from === $to->id ? 'assignment.rescheduled' : 'assignment.reassigned', 'DistributionAssignment', $a->id, ['center_id' => $from, 'scheduled_on' => $previousDate], ['center_id' => $to->id, 'scheduled_on' => $newDate, 'reason' => $reason]);

            return $a;
        });
    }

    /** Fixed distribution list of one center for a campaign. */
    public function listForCenter(Campaign $c, Center $center): Collection
    {
        return DistributionAssignment::where('campaign_id', $c->id)->where('center_id', $center->id)->get();
    }
}
