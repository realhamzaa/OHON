<?php

namespace App\Modules\Approvals\Services;

use App\Models\User;
use App\Modules\Access\Services\AccessService;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Imports\Services\SavedListService;
use App\Modules\Inventory\Services\InventoryService;
use App\Modules\Notifications\Services\NotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Configurable approvals: each type has ordered steps, each step names the permission an approver needs.
 * No configuration = one step needing approvals.decide. The requester cannot decide their own request
 * unless they hold approvals.self_approve. Approving the last step runs the action.
 */
class ApprovalService
{
    public const TYPES = [
        'stock_adjustment' => 'تعديل مخزون',
        'list_approval' => 'اعتماد قائمة',
        'beneficiary_change' => 'تعديل استثنائي لمستفيد',
    ];

    public function __construct(private AccessService $access = new AccessService()) {}

    public function steps(string $org, string $type): array
    {
        $rows = DB::table('approval_flows')->where('organization_id', $org)->where('type', $type)->orderBy('step_no')->get();
        if ($rows->isEmpty()) {
            return [(object) ['step_no' => 1, 'permission' => 'approvals.decide']];
        }

        return $rows->all();
    }

    /** Replace the steps of a type. $permissions = ordered list; empty = back to the default. */
    public function configure(string $org, string $type, array $permissions, ?User $actor = null): void
    {
        if (! isset(self::TYPES[$type])) {
            throw ValidationException::withMessages(['type' => 'نوع الموافقة غير معروف.']);
        }
        $permissions = array_values(array_filter(array_map('trim', $permissions)));
        foreach ($permissions as $p) {
            if (! in_array($p, \App\Modules\Access\Services\PermissionCatalog::ALL, true)) {
                throw ValidationException::withMessages(['permissions' => 'صلاحية غير معروفة.']);
            }
        }
        DB::transaction(function () use ($org, $type, $permissions, $actor) {
            DB::table('approval_flows')->where('organization_id', $org)->where('type', $type)->delete();
            foreach ($permissions as $i => $p) {
                DB::table('approval_flows')->insert(['id' => (string) Str::uuid(), 'organization_id' => $org, 'type' => $type, 'step_no' => $i + 1,
                    'permission' => $p, 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->access->audit($actor, $org, 'approval.flow_configured', 'ApprovalFlow', $type, null, ['steps' => $permissions]);
        });
    }

    public function request(string $org, string $type, array $payload, string $reason, ?User $actor, ?string $subjectType = null, ?string $subjectId = null, ?string $center = null, ?array $snapshot = null): string
    {
        if (! isset(self::TYPES[$type]) && !(isset(OperationPolicies::ACTIONS[$type]) && $snapshot)) {
            throw ValidationException::withMessages(['type' => 'نوع الموافقة غير معروف.']);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'السبب مطلوب.']);
        }
        $id = (string) Str::uuid();
        DB::table('approval_requests')->insert(['id' => $id, 'organization_id' => $org, 'type' => $type, 'subject_type' => $subjectType, 'subject_id' => $subjectId,
            'center_id'=>$center,'policy_snapshot'=>$snapshot ? json_encode($snapshot, JSON_THROW_ON_ERROR) : null,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'reason' => $reason, 'requested_by' => $actor?->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->access->audit($actor, $org, 'approval.requested', 'ApprovalRequest', $id, null, ['type' => $type, 'reason' => $reason]);
        $this->notifyStep($org, $type, 1, $id, $snapshot, $center, $actor?->id);

        return $id;
    }

    private function notifyStep(string $org,string $type,int $step,string $id,?array $snapshot=null,?string $center=null,?int $requester=null): void
    {
        $notifications=app(NotificationService::class);
        $title='طلب موافقة جديد: '.(self::TYPES[$type] ?? OperationPolicies::ACTIONS[$type]);
        if (!$snapshot) {
            $perm=$this->steps($org,$type)[$step-1]->permission ?? 'approvals.decide';
            $notifications->toPermission($org,$perm,'approval',$title,null,'/admin/approvals');
            return;
        }
        $ids=DB::table('memberships')->where('organization_id',$org)->where('is_active',true)->distinct()->pluck('user_id');
        $policy=app(OperationPolicies::class);
        foreach (User::whereIn('id',$ids)->where('is_active',true)->get() as $user) {
            if ($user->id!==$requester && $policy->actorMatches($org,$snapshot[$step-1],$user,$center)) {
                $notifications->toUser($org,$user->id,'approval',$title,null,'/admin/approvals');
            }
        }
    }

    public function decide(string $org, string $requestId, string $decision, ?string $reason, User $actor): object
    {
        if (! in_array($decision, ['approve', 'reject', 'cancel'], true)) {
            throw ValidationException::withMessages(['decision' => 'القرار غير صالح.']);
        }
        return DB::transaction(function () use ($org, $requestId, $decision, $reason, $actor) {
            $r = DB::table('approval_requests')->where('id', $requestId)->where('organization_id', $org)->lockForUpdate()->first();
            abort_unless($r, 404);
            if ($r->status !== 'pending') {
                throw ValidationException::withMessages(['request' => 'تم البت في هذا الطلب مسبقاً.']);
            }
            $snapshot=$r->policy_snapshot ? json_decode($r->policy_snapshot,true,flags:JSON_THROW_ON_ERROR) : null;
            if (!$snapshot && $decision==='reject' && trim((string)$reason)==='') {
                throw ValidationException::withMessages(['reason'=>__('سبب الرفض مطلوب.')]);
            }
            $steps=$snapshot ?? $this->steps($org,$r->type);
            if ($decision==='cancel') {
                abort_unless($actor->id===$r->requested_by || $this->access->isOrganizationAdmin($actor,$org),403);
                DB::table('approval_requests')->where('id',$requestId)->update(['status'=>'cancelled','decided_at'=>now(),'updated_at'=>now()]);
                $this->onRejected($org,$r,$actor);
                $this->access->audit($actor,$org,'approval.cancelled','ApprovalRequest',$requestId,null,['reason'=>$reason]);
                if ($r->requested_by && $r->requested_by!==$actor->id) {
                    app(NotificationService::class)->toUser($org,$r->requested_by,'approval_result',__('أُلغي طلب الموافقة.'),$reason,'/admin/approvals');
                }
                return DB::table('approval_requests')->where('id',$requestId)->first();
            }
            if (!$this->canDecide($org,$r,$actor)) {
                throw ValidationException::withMessages(['permission'=>__('لا يمكنك البت في هذا الطلب.')]);
            }

            DB::table('approval_decisions')->insert(['id' => (string) Str::uuid(), 'approval_request_id' => $r->id, 'step_no' => $r->current_step,
                'user_id' => $actor->id, 'decision' => $decision, 'reason' => $reason, 'created_at' => now()]);

            if ($decision === 'reject') {
                DB::table('approval_requests')->where('id', $r->id)->update(['status' => 'rejected', 'decided_at' => now(), 'updated_at' => now()]);
                $this->onRejected($org, $r, $actor);
            } elseif ($r->current_step >= count($steps)) {
                DB::table('approval_requests')->where('id', $r->id)->update(['status' => 'approved', 'decided_at' => now(), 'updated_at' => now()]);
                $this->apply($org, $r, $actor);
            } else {
                DB::table('approval_requests')->where('id', $r->id)->update(['current_step' => $r->current_step + 1, 'updated_at' => now()]);
                $this->notifyStep($org, $r->type, $r->current_step + 1, $r->id, $snapshot, $r->center_id, $r->requested_by);
            }
            $this->access->audit($actor, $org, 'approval.' . $decision, 'ApprovalRequest', $r->id, null, ['step' => $r->current_step, 'reason' => $reason]);

            if ($r->requested_by && $r->requested_by !== $actor->id && ($decision === 'reject' || $r->current_step >= count($steps))) {
                app(NotificationService::class)->toUser($org, (int) $r->requested_by, 'approval_result',
                    ($decision === 'approve' ? 'تمت الموافقة: ' : 'تم الرفض: ') . (self::TYPES[$r->type] ?? OperationPolicies::ACTIONS[$r->type]), $reason, '/admin/approvals');
            }

            return DB::table('approval_requests')->where('id', $r->id)->first();
        });
    }

    private function apply(string $org, object $r, User $actor): void
    {
        $p = json_decode((string) $r->payload, true) ?: [];
        $requester = $r->requested_by ? User::find($r->requested_by) : $actor;

        if ($r->policy_snapshot) {
            abort_unless($requester,403);
            app(OperationExecutor::class)->apply($org,$r->type,$p,$r->center_id,$requester);
            return;
        }
        switch ($r->type) {
            case 'stock_adjustment':
                app(InventoryService::class)->applyAdjustment($org, $p['batch_id'], (float) $p['delta'], (string) $r->reason, $requester);
                break;
            case 'list_approval':
                app(SavedListService::class)->markApproved($org, $p['version_id'], $actor);
                break;
            case 'beneficiary_change':
                $b = Beneficiary::where('organization_id', $org)->findOrFail($p['beneficiary_id']);
                app(BeneficiaryService::class)->update($b, $p['changes'] ?? [], $requester);
                break;
        }
    }

    private function onRejected(string $org, object $r, User $actor): void
    {
        if ($r->type === 'list_approval') {
            $p = json_decode((string) $r->payload, true) ?: [];
            DB::table('saved_list_versions')->where('id', $p['version_id'] ?? '')->where('organization_id', $org)->where('status', 'pending')->update(['status' => 'draft']);
        }
    }

    public function canView(string $org,object $request,User $actor): bool
    {
        if ($request->requested_by===$actor->id || $this->access->isOrganizationAdmin($actor,$org)) {
            return true;
        }
        if (!$request->policy_snapshot) {
            return $this->access->can($actor,$org,'approvals.decide');
        }
        $policy=app(OperationPolicies::class);
        foreach (json_decode($request->policy_snapshot,true,flags:JSON_THROW_ON_ERROR) as $step) {
            if ($policy->actorMatches($org,$step,$actor,$request->center_id)) {
                return true;
            }
        }
        return false;
    }

    public function canDecide(string $org, object $r, User $u): bool
    {
        if ($r->status !== 'pending' || !$u->is_active) {
            return false;
        }
        if ($r->policy_snapshot) {
            $steps=json_decode($r->policy_snapshot,true,flags:JSON_THROW_ON_ERROR);
            return $r->requested_by!==$u->id
                && app(OperationPolicies::class)->actorMatches($org,$steps[$r->current_step-1] ?? [],$u,$r->center_id);
        }
        $steps=$this->steps($org,$r->type);
        $permission=$steps[$r->current_step-1]->permission ?? null;

        return $permission && $this->access->can($u,$org,$permission)
            && ($r->requested_by!==$u->id || $this->access->can($u,$org,'approvals.self_approve'));
    }
}
