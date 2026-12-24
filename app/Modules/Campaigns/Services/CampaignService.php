<?php

namespace App\Modules\Campaigns\Services;

use App\Models\User;
use App\Modules\Access\Services\AccessService;
use App\Modules\Campaigns\Models\AidType;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAidItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CampaignService
{
    /** Allowed status changes. */
    private const FLOW = [
        'draft' => ['preparing', 'cancelled'],
        'preparing' => ['approved', 'draft', 'cancelled'],
        'approved' => ['active', 'cancelled'],
        'active' => ['closed', 'cancelled'],
        'closed' => [],
        'cancelled' => [],
    ];

    public function __construct(private AccessService $access = new AccessService()) {}

    public function createAidType(string $orgId, string $name, ?string $code = null, string $unit = 'unit'): AidType
    {
        return DB::transaction(fn () => AidType::create(['organization_id' => $orgId, 'name' => $name,
            'code' => $code ?? app(\App\Modules\Core\Services\PublicReference::class)->next($orgId, 'aid_type'), 'unit' => $unit]));
    }

    public function create(string $orgId, string $name, ?string $code = null, ?string $starts = null, ?string $ends = null, ?string $ownerCenter = null): Campaign
    {
        return DB::transaction(fn () => Campaign::create(['organization_id' => $orgId, 'name' => $name,
            'code' => $code ?? app(\App\Modules\Core\Services\PublicReference::class)->next($orgId, 'campaign'),
            'status' => 'draft', 'owner_center_id'=>$ownerCenter, 'starts_on' => $starts, 'ends_on' => $ends]));
    }

    /** Add or replace an aid item. Only while the campaign is draft or preparing. */
    public function setAidItem(Campaign $c, AidType $type, string $mode, float $base, float $perMember = 0, ?array $rules = null, ?array $stockPlan = null): CampaignAidItem
    {
        if ($type->organization_id !== $c->organization_id) {
            throw new InvalidArgumentException('Aid type belongs to another organization.');
        }
        if (! in_array($c->status, ['draft', 'preparing'], true)) {
            throw ValidationException::withMessages(['status' => 'بنود المساعدة تتغير فقط أثناء المسودة أو التحضير.']);
        }
        if (! in_array($mode, ['individual', 'household'], true) || $base < 0 || $perMember < 0) {
            throw ValidationException::withMessages(['mode' => 'النمط أو الكمية غير صالحين.']);
        }

        return DB::transaction(function () use ($c,$type,$mode,$base,$perMember,$rules,$stockPlan) {
            $locked=Campaign::whereKey($c->id)->lockForUpdate()->firstOrFail();
            if (!in_array($locked->status,['draft','preparing'],true)) {
                throw ValidationException::withMessages(['status'=>__('بنود المساعدة تتغير فقط أثناء المسودة أو التحضير.')]);
            }
            $line=CampaignAidItem::updateOrCreate(
                ['campaign_id'=>$c->id,'aid_type_id'=>$type->id],
                ['organization_id'=>$c->organization_id,'mode'=>$mode,'base_quantity'=>$base,'per_member_quantity'=>$perMember,'eligibility_rules'=>$rules],
            );
            if ($stockPlan !== null) {
                $ids=array_column($stockPlan,'stock_item_id');
                $valid=DB::table('stock_items')->where('organization_id',$c->organization_id)->where('is_active',true)->whereIn('id',$ids)->count();
                if ($valid!==count($ids)) {
                    throw ValidationException::withMessages(['stock_plan'=>__('اختر أصناف مخزون نشطة ومختلفة.')]);
                }
                DB::table('campaign_stock_plans')->where('campaign_aid_item_id',$line->id)->whereNotIn('stock_item_id',$ids)->delete();
                foreach ($stockPlan as $row) {
                    DB::table('campaign_stock_plans')->updateOrInsert(['campaign_aid_item_id'=>$line->id,'stock_item_id'=>$row['stock_item_id']],[
                        'id'=>(string)\Illuminate\Support\Str::uuid(),'planned_quantity'=>$row['planned_quantity'],'units_per_entitlement'=>$row['units_per_entitlement'],
                    ]);
                }
            }

            return $line;
        },3);
    }

    public function transition(Campaign $c, string $to, ?User $actor = null, ?string $reason = null): Campaign
    {
        return DB::transaction(function () use ($c, $to, $actor, $reason) {
            $c = Campaign::whereKey($c->id)->lockForUpdate()->firstOrFail();

            if (! in_array($to, self::FLOW[$c->status] ?? [], true)) {
                throw ValidationException::withMessages(['status' => 'لا يمكن تغيير حالة الحملة من ' . $c->status . ' إلى ' . $to . '.']);
            }
            if (in_array($to, ['approved', 'cancelled'], true)) {
                $perm = $to === 'approved' ? 'campaigns.approve' : 'campaigns.cancel';
                if (! $actor || ! $this->access->can($actor, $c->organization_id, $perm)) {
                    throw ValidationException::withMessages(['permission' => "لا تملك الصلاحية المطلوبة ({$perm})."]);
                }
            }
            if ($to === 'approved' && ! $c->items()->exists()) {
                throw ValidationException::withMessages(['items' => 'أضف بند مساعدة واحداً على الأقل قبل الاعتماد.']);
            }
            if ($to === 'cancelled' && ($reason === null || trim($reason) === '')) {
                throw ValidationException::withMessages(['reason' => 'سبب الإلغاء مطلوب.']);
            }

            $old = $c->status;
            $c->status = $to;
            if ($to === 'approved') {
                $c->approved_by = $actor->id;
                $c->approved_at = now();
            }
            if ($to === 'cancelled') {
                $c->cancel_reason = $reason;
            }
            $c->save();
            $released = in_array($to,['closed','cancelled'],true)
                ? app(\App\Modules\Inventory\Services\InventoryService::class)->releaseCampaign($c->organization_id,$c->id) : 0;
            $this->access->audit($actor, $c->organization_id, 'campaign.status_changed', 'Campaign', $c->id, ['status' => $old],
                ['status' => $to, 'reason' => $reason, 'released_reservations'=>$released]);

            return $c;
        });
    }
}
