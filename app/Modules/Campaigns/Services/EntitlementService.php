<?php

namespace App\Modules\Campaigns\Services;

use App\Models\User;
use App\Modules\Access\Services\AccessService;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Models\HouseholdMember;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\Entitlement;
use App\Modules\Campaigns\Models\EntitlementDelivery;
use App\Modules\Campaigns\Models\EntitlementItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EntitlementService
{
    public function __construct(
        private EligibilityService $eligibility = new EligibilityService(),
        private AccessService $access = new AccessService(),
    ) {}

    private static function cents(float|string $v): int
    {
        return (int) round(((float) $v) * 100);
    }

    /**
     * Create entitlements for a campaign (only while preparing). Safe to run again:
     * existing entitlements and items are kept, so earlier snapshots never change.
     * $beneficiaryIds = manual selection; null = every beneficiary of the organization.
     * Returns the number of entitlement items created.
     */
    public function generate(Campaign $c, ?array $beneficiaryIds = null): int
    {
        $c = Campaign::findOrFail($c->id); // always judge by the stored status, not a stale object
        if ($c->status !== 'preparing') {
            throw ValidationException::withMessages(['status' => 'يتم توليد الاستحقاقات أثناء مرحلة التحضير فقط.']);
        }

        return DB::transaction(function () use ($c, $beneficiaryIds) {
            $items = $c->items()->get();
            $q = Beneficiary::where('organization_id', $c->organization_id);
            if ($beneficiaryIds !== null) {
                $q->whereIn('id', $beneficiaryIds);
            }
            $created = 0;

            foreach ($q->lazyById(500) as $b) {
                $membership = HouseholdMember::where('beneficiary_id', $b->id)->whereNull('left_at')->first();
                $size = $membership ? $membership->household->currentMembers()->count() + $membership->household->currentResidents()->count() : null;

                foreach ($items as $item) {
                    if (! $this->eligibility->isEligible($b, $item->eligibility_rules)) {
                        continue;
                    }
                    if ($item->mode === 'household') {
                        if (! $membership) {
                            continue;
                        }
                        $e = Entitlement::firstOrCreate(
                            ['campaign_id' => $c->id, 'household_id' => $membership->household_id],
                            ['organization_id' => $c->organization_id, 'member_count' => $size],
                        );
                        $qty = (float) $item->base_quantity + (float) $item->per_member_quantity * $size;
                    } else {
                        if ($membership) {
                            continue;
                        }
                        $e = Entitlement::firstOrCreate(
                            ['campaign_id' => $c->id, 'beneficiary_id' => $b->id],
                            ['organization_id' => $c->organization_id, 'member_count' => 1],
                        );
                        $qty = (float) $item->base_quantity + (float) $item->per_member_quantity;
                    }
                    $ei = EntitlementItem::firstOrCreate(
                        ['entitlement_id' => $e->id, 'aid_type_id' => $item->aid_type_id],
                        ['organization_id' => $c->organization_id, 'entitled_quantity' => $qty,
                            'eligibility_snapshot'=>json_encode($item->eligibility_rules,JSON_THROW_ON_ERROR)],
                    );
                    $created += $ei->wasRecentlyCreated ? 1 : 0;
                }
            }

            return $created;
        });
    }

    public function recheckEligibility(Entitlement $entitlement,array $typeIds): array
    {
        $items=EntitlementItem::where('entitlement_id',$entitlement->id)->whereIn('aid_type_id',$typeIds)->get();
        $people=Beneficiary::where('organization_id',$entitlement->organization_id)->where('is_active',true);
        if ($entitlement->beneficiary_id) {
            $people->whereKey($entitlement->beneficiary_id);
        } else {
            $people->whereIn('id',HouseholdMember::where('household_id',$entitlement->household_id)->whereNull('left_at')->select('beneficiary_id'));
        }
        $evidence = [];
        foreach ($items as $item) {
            if ($item->eligibility_snapshot === null) {
                $evidence[] = ['item_id'=>$item->id,'aid_type_id'=>$item->aid_type_id,'reason'=>'legacy_entitlement'];
                continue;
            }
            $rules = json_decode($item->eligibility_snapshot,true,flags:JSON_THROW_ON_ERROR);
            $matched = null;
            foreach ((clone $people)->lazyById(100) as $person) {
                $decision = $this->eligibility->decision($person,$rules);
                if ($decision['matches']) {
                    $matched = ['beneficiary_id'=>$person->id] + $decision;
                    break;
                }
            }
            if (!$matched) {
                throw ValidationException::withMessages(['eligibility'=>__('لم يعد السجل يطابق شروط الاستحقاق المحفوظة للحملة.')]);
            }
            $evidence[] = ['item_id'=>$item->id,'aid_type_id'=>$item->aid_type_id] + $matched;
        }

        return $evidence;
    }

    /**
     * Record a (possibly partial) delivery: [aid_type_id => quantity]. Locks the entitlement
     * rows so two devices cannot deliver the same quantity twice.
     */
    public function recordDelivery(Entitlement $e, array $quantities, ?User $actor = null, ?string $centerId = null, ?string $receiptId = null): Entitlement
    {
        return DB::transaction(function () use ($e, $quantities, $actor, $centerId, $receiptId) {
            $campaign = Campaign::whereKey($e->campaign_id)->lockForUpdate()->firstOrFail();
            $e = Entitlement::whereKey($e->id)->lockForUpdate()->firstOrFail();

            if ($campaign->status !== 'active') {
                throw ValidationException::withMessages(['campaign' => 'التسليم مسموح فقط أثناء كون الحملة نشطة.']);
            }
            if ($e->status === 'closed' || $e->status === 'complete') {
                throw ValidationException::withMessages(['entitlement' => 'الاستحقاق ' . (['complete' => 'مكتمل', 'closed' => 'مغلق'][$e->status] ?? $e->status) . ' ولا يمكن التسليم عليه.']);
            }
            if ($e->beneficiary_id) {
                Beneficiary::whereKey($e->beneficiary_id)->lockForUpdate()->firstOrFail();
                if (HouseholdMember::where('beneficiary_id', $e->beneficiary_id)->whereNull('left_at')->exists()) {
                    throw ValidationException::withMessages(['entitlement' => __('عضو الأسرة يستلم من خلال استحقاق أسرته فقط.')]);
                }
            }
            $items = EntitlementItem::where('entitlement_id', $e->id)->lockForUpdate()->get()->keyBy('aid_type_id');
            $any = false;

            foreach ($quantities as $aidTypeId => $qty) {
                if (self::cents($qty) === 0) {
                    continue;
                }
                $item = $items->get($aidTypeId);
                if (! $item) {
                    throw ValidationException::withMessages(['quantities' => 'نوع المساعدة غير موجود ضمن هذا الاستحقاق.']);
                }
                if (self::cents($qty) < 0 || self::cents($qty) > self::cents($item->remaining())) {
                    throw ValidationException::withMessages(['quantities' => 'الكمية يجب أن تكون موجبة وألا تزيد عن المتبقي.']);
                }
                $item->delivered_quantity = number_format((float) $item->delivered_quantity + (float) $qty, 2, '.', '');
                $item->save();
                EntitlementDelivery::create([
                    'organization_id' => $e->organization_id, 'entitlement_id' => $e->id, 'entitlement_item_id' => $item->id,
                    'quantity' => $qty, 'recorded_by' => $actor?->id, 'center_id' => $centerId, 'receipt_id' => $receiptId,
                ]);
                $any = true;
            }
            if (! $any) {
                throw ValidationException::withMessages(['quantities' => 'أدخل كمية واحدة على الأقل.']);
            }

            $complete = $items->every(fn ($i) => self::cents($i->delivered_quantity) >= self::cents($i->entitled_quantity));
            $e->status = $complete ? 'complete' : 'partial';
            $e->save();
            $this->access->audit($actor, $e->organization_id, 'entitlement.delivery_recorded', 'Entitlement', $e->id, null, [
                'quantities' => $quantities, 'status' => $e->status, 'center_id' => $centerId, 'receipt_id' => $receiptId,
            ]);

            return $e;
        });
    }

    /** Recompute delivered quantities while preserving the original ledger lines. */
    public function reverseReceipt(Entitlement $entitlement, string $receiptId): void
    {
        $items = EntitlementItem::where('entitlement_id', $entitlement->id)->lockForUpdate()->get()->keyBy('id');
        $lines = EntitlementDelivery::where('organization_id', $entitlement->organization_id)
            ->where('entitlement_id', $entitlement->id)->where('receipt_id', $receiptId)->get();
        foreach ($lines->groupBy('entitlement_item_id') as $itemId => $deliveries) {
            $item = $items->get($itemId);
            $deduction = $deliveries->sum(fn ($line) => self::cents($line->quantity));
            if (! $item || $deduction > self::cents($item->delivered_quantity)) {
                throw ValidationException::withMessages(['receipt' => \App\Support\LocalizedText::display('كميات الإيصال لا تطابق سجل الاستحقاق.')]);
            }
            $item->update(['delivered_quantity' => number_format((self::cents($item->delivered_quantity) - $deduction) / 100, 2, '.', '')]);
        }
        if ($entitlement->status !== 'closed' && $lines->isNotEmpty()) {
            $complete = $items->every(fn ($item) => self::cents($item->remaining()) === 0);
            $partial = $items->contains(fn ($item) => self::cents($item->delivered_quantity) > 0);
            $entitlement->update(['status' => $complete ? 'complete' : ($partial ? 'partial' : 'open')]);
        }
    }

    /** Close without full delivery. Needs a reason and the entitlements.close permission. Undelivered stays undelivered. */
    public function close(Entitlement $e, string $reason, ?User $actor): Entitlement
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'السبب مطلوب.']);
        }
        if (! $actor || ! $this->access->can($actor, $e->organization_id, 'entitlements.close')) {
            throw ValidationException::withMessages(['permission' => 'لا تملك صلاحية إغلاق الاستحقاق (entitlements.close).']);
        }

        return DB::transaction(function () use ($e, $reason, $actor) {
            $e = Entitlement::whereKey($e->id)->lockForUpdate()->firstOrFail();
            if ($e->status === 'complete' || $e->status === 'closed') {
                throw ValidationException::withMessages(['entitlement' => 'الاستحقاق مغلق أو مكتمل مسبقاً.']);
            }
            $old = $e->status;
            $e->update(['status' => 'closed', 'closed_reason' => $reason, 'closed_by' => $actor->id, 'closed_at' => now()]);
            $this->access->audit($actor, $e->organization_id, 'entitlement.closed', 'Entitlement', $e->id, ['status' => $old], ['reason' => $reason]);

            return $e;
        });
    }

    /** Remaining quantities per aid type: [aid_type_id => string]. */
    public function remaining(Entitlement $e): array
    {
        return EntitlementItem::where('entitlement_id', $e->id)->get()->mapWithKeys(fn ($i) => [$i->aid_type_id => $i->remaining()])->all();
    }
}
