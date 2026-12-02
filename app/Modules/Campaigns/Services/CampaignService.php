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

    public function createAidType(string $orgId, string $name, string $code, string $unit = 'unit'): AidType
    {
        return AidType::create(['organization_id' => $orgId, 'name' => $name, 'code' => $code, 'unit' => $unit]);
    }

    public function create(string $orgId, string $name, string $code): Campaign
    {
        return Campaign::create(['organization_id' => $orgId, 'name' => $name, 'code' => $code, 'status' => 'draft']);
    }

    /** Add or replace an aid item. Only while the campaign is draft or preparing. */
    public function setAidItem(Campaign $c, AidType $type, string $mode, float $base, float $perMember = 0, ?array $rules = null): CampaignAidItem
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

        return CampaignAidItem::updateOrCreate(
            ['campaign_id' => $c->id, 'aid_type_id' => $type->id],
            ['organization_id' => $c->organization_id, 'mode' => $mode, 'base_quantity' => $base, 'per_member_quantity' => $perMember, 'eligibility_rules' => $rules],
        );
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
            $this->access->audit($actor, $c->organization_id, 'campaign.status_changed', 'Campaign', $c->id, ['status' => $old], ['status' => $to, 'reason' => $reason]);

            return $c;
        });
    }
}
