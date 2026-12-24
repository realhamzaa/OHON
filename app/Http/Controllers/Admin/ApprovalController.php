<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Access\Models\Membership;
use App\Modules\Access\Services\AccessService;
use App\Modules\Access\Services\PermissionCatalog;
use App\Modules\Approvals\Services\ApprovalService;
use App\Modules\Approvals\Services\OperationPolicies;
use App\Modules\Core\Services\CanonicalOrganization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ApprovalController extends AdminController
{
    public function __construct(private ApprovalService $svc, private OperationPolicies $policies, private AccessService $access) {}

    protected function orgId(Request $request): string
    {
        $org=app(CanonicalOrganization::class)->get()?->id;
        abort_unless($org && $this->policies->member($org,$request->user()->id),403);

        return $org;
    }

    public function index(Request $request)
    {
        $org=$this->orgId($request);
        $user=$request->user();
        $admin=$this->access->isOrganizationAdmin($user,$org);
        $filters=$request->validate(['status'=>'nullable|in:pending,approved,rejected,cancelled','type'=>'nullable|string|max:40','center'=>'nullable|uuid']);
        $query=DB::table('approval_requests as req')->leftJoin('users as requester','requester.id','=','req.requested_by')
            ->leftJoin('centers as center','center.id','=','req.center_id')->where('req.organization_id',$org)
            ->when(isset($filters['status']),fn ($q)=>$q->where('req.status',$filters['status']))
            ->when(isset($filters['type']),fn ($q)=>$q->where('req.type',$filters['type']))
            ->when(isset($filters['center']),fn ($q)=>$q->where('req.center_id',$filters['center']))
            ->orderByDesc('req.created_at')->orderBy('req.id')->select('req.*','requester.name as requester_name','center.name as center_name');
        $rows=collect();
        foreach ($query->lazy(100) as $item) {
            if ($admin || $this->svc->canView($org,$item,$user)) {
                $rows->push($item);
            }
            if ($rows->count()===100) {
                break;
            }
        }
        abort_unless($admin || $rows->isNotEmpty() || $this->access->can($user,$org,'approvals.decide')
            || DB::table('approval_requests')->where('organization_id',$org)->where('requested_by',$user->id)->exists(),403);
        $decisions=DB::table('approval_decisions')->whereIn('approval_request_id',$rows->pluck('id'))->orderBy('created_at')->get()->groupBy('approval_request_id');
        $types=ApprovalService::TYPES + OperationPolicies::ACTIONS;
        $centerIds=Membership::where('organization_id',$org)->where('user_id',$user->id)->where('is_active',true)->pluck('center_id');
        $centers=DB::table('centers')->where('organization_id',$org)
            ->when(!$centerIds->contains(null),fn ($q)=>$q->whereIn('id',$centerIds))->orderBy('name')->pluck('name','id');
        $staff=$admin ? DB::table('users')->where('users.is_active',true)->whereIn('id',Membership::where('organization_id',$org)
            ->where('is_active',true)->select('user_id'))->orderBy('name')->pluck('name','id') : collect();

        return view('admin.approvals.index',[
            'rows'=>$rows,'decisions'=>$decisions,'svc'=>$this->svc,'org'=>$org,'types'=>$types,'centers'=>$centers,'filters'=>$filters,
            'policies'=>collect(OperationPolicies::ACTIONS)->map(fn ($label,$action)=>$this->policies->steps($org,$action)),
            'staff'=>$staff,'actions'=>OperationPolicies::ACTIONS,'canConfigure'=>$admin,
            'flows'=>collect(ApprovalService::TYPES)->map(fn ($label,$type)=>collect($this->svc->steps($org,$type))->pluck('permission')->all()),
            'permissions'=>PermissionCatalog::ALL,
        ]);
    }

    public function decide(Request $request,string $approval)
    {
        $data=$request->validate(['decision'=>'required|in:approve,reject,cancel','reason'=>'nullable|string|max:500']);
        $this->svc->decide($this->orgId($request),$approval,$data['decision'],$data['reason'] ?? null,$request->user());

        return back()->with('ok',__('تم تسجيل القرار.'));
    }

    public function configure(Request $request)
    {
        $org=$this->orgId($request);
        abort_unless($this->access->isOrganizationAdmin($request->user(),$org),403);
        $data=$request->validate(['type'=>'required|string','steps'=>'nullable|array|max:5','steps.*'=>'nullable|string|max:80']);
        $this->svc->configure($org,$data['type'],$data['steps'] ?? [],$request->user());

        return back()->with('ok',__('تم حفظ سياسة الموافقة.'));
    }

    public function policy(Request $request)
    {
        $data=$request->validate(['action'=>'required|string|max:40','steps'=>'nullable|array|max:5',
            'steps.*.kind'=>'nullable|in:administrator,supervisor,designated','steps.*.user_id'=>'nullable|integer']);
        $this->policies->save($this->orgId($request),$data['action'],$data['steps'] ?? [],$request->user());

        return back()->with('ok',__('تم حفظ سياسة الموافقة.'));
    }
}
