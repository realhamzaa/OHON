<?php

namespace App\Modules\Approvals\Services;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Services\AccessService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OperationPolicies
{
    public const ACTIONS = [
        'employee_add'=>'إضافة موظف', 'employee_edit'=>'تعديل ملف موظف', 'employee_role'=>'تغيير دور الموظف',
        'campaign_create'=>'إنشاء حملة', 'campaign_edit'=>'تعديل حملة', 'campaign_publish'=>'نشر حملة',
        'distribution_event'=>'تعيين أو إعادة تعيين التوزيع',
        'stock_record'=>'إضافة أو تعديل بيانات صنف', 'stock_receive'=>'استلام مخزون',
        'stock_move'=>'حركات مخزون حساسة', 'stock_adjustment'=>'تعديل مخزون', 'stock_reserve'=>'حجز أو تحرير مخزون',
    ];

    public function __construct(private AccessService $access) {}

    public function steps(string $org, string $action): ?array
    {
        $raw=DB::table('operation_approval_policies')->where('organization_id',$org)->where('action',$action)->value('steps');
        return $raw === null ? null : json_decode($raw,true,flags:JSON_THROW_ON_ERROR);
    }

    public function save(string $org, string $action, array $steps, User $actor): void
    {
        abort_unless($this->access->isOrganizationAdmin($actor,$org),403);
        if (!isset(self::ACTIONS[$action]) || count($steps)>5) {
            throw ValidationException::withMessages(['action'=>__('نوع الموافقة غير معروف.')]);
        }
        $effective=[];
        foreach ($steps as $step) {
            $kind=$step['kind'] ?? '';
            if ($kind==='') {
                continue;
            }
            if (!in_array($kind,['administrator','supervisor','designated'],true)
                || ($kind==='designated' && !$this->member($org,(int)($step['user_id'] ?? 0)))) {
                throw ValidationException::withMessages(['steps'=>__('اختر معتمدًا صالحًا من موظفي المنظمة.')]);
            }
            $effective[]=$kind==='designated' ? ['kind'=>$kind,'user_id'=>(int)$step['user_id']] : ['kind'=>$kind];
        }
        DB::transaction(function () use ($org,$action,$effective,$actor) {
            $before=$this->steps($org,$action);
            DB::table('operation_approval_policies')->upsert([['organization_id'=>$org,'action'=>$action,
                'steps'=>json_encode($effective,JSON_THROW_ON_ERROR)]],['organization_id','action'],['steps']);
            $this->access->audit($actor,$org,'approval.policy_updated','ApprovalPolicy',$action,['steps'=>$before],['steps'=>$effective]);
        });
    }

    public function submit(string $org, string $action, array $payload, User $requester, ?string $center = null, ?string $reason = null): ?string
    {
        $steps=$this->steps($org,$action);
        if (!$steps) {
            return null;
        }
        foreach ($steps as $step) {
            if ($step['kind']==='designated' && !$this->withinScope($org,(int)$step['user_id'],$center)) {
                throw ValidationException::withMessages(['policy'=>__('المعتمد المحدد لا يملك عضوية نشطة في نطاق الطلب.')]);
            }
        }

        return app(ApprovalService::class)->request($org,$action,$payload,$reason ?? __(self::ACTIONS[$action]),$requester,
            center: $center, snapshot: $steps);
    }

    public function execute(string $org,string $action,array $payload,User $actor,?string $center=null,?string $reason=null): array
    {
        return DB::transaction(function () use ($org,$action,$payload,$actor,$center,$reason) {
            if ($id=$this->submit($org,$action,$payload,$actor,$center,$reason)) {
                return ['pending'=>true,'id'=>$id];
            }

            return ['pending'=>false,'result'=>app(OperationExecutor::class)->apply($org,$action,$payload,$center,$actor)];
        },3);
    }

    public function member(string $org, int $id): bool
    {
        return Membership::where('organization_id',$org)->where('user_id',$id)->where('is_active',true)
            ->whereHas('user',fn ($query)=>$query->where('is_active',true))->exists();
    }

    public function withinScope(string $org, int $id, ?string $center): bool
    {
        return Membership::where('organization_id',$org)->where('user_id',$id)->where('is_active',true)
            ->where(fn ($query)=>$query->whereNull('center_id')->when($center,fn ($scope)=>$scope->orWhere('center_id',$center)))
            ->whereHas('user',fn ($query)=>$query->where('is_active',true))->exists();
    }

    public function actorMatches(string $org, array $step, User $user, ?string $center): bool
    {
        return match ($step['kind'] ?? '') {
            'administrator'=>$this->access->isOrganizationAdmin($user,$org),
            'supervisor'=>$this->access->can($user,$org,'approvals.supervise',$center),
            'designated'=>(int)$step['user_id']===$user->id && $this->withinScope($org,$user->id,$center),
            default=>false,
        };
    }
}
