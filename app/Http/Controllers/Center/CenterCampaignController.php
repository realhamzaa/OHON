<?php

namespace App\Http\Controllers\Center;

use App\Http\Controllers\Controller;
use App\Modules\Approvals\Services\OperationPolicies;
use App\Modules\Campaigns\Models\Campaign;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CenterCampaignController extends Controller
{
    public function index(Request $request)
    {
        $membership=$request->attributes->get('center_membership');
        $campaigns=Campaign::where('organization_id',$membership->organization_id)->where('owner_center_id',$membership->center_id)
            ->orderByDesc('created_at')->simplePaginate(20);

        return view('center.campaigns',compact('campaigns'));
    }

    public function store(Request $request,OperationPolicies $policies)
    {
        $membership=$request->attributes->get('center_membership');
        $data=$this->dates($request)+$request->validate(['name'=>'required|string|max:200']);
        $outcome=$policies->execute($membership->organization_id,'campaign_create',$data,$request->user(),$membership->center_id);

        return back()->with('ok',$outcome['pending'] ? 'أُرسل الطلب للموافقة.' : 'تم إنشاء الحملة (مسودة).');
    }

    public function update(Request $request,Campaign $campaign,OperationPolicies $policies)
    {
        $membership=$request->attributes->get('center_membership');
        abort_unless($campaign->organization_id===$membership->organization_id && $campaign->owner_center_id===$membership->center_id,404);
        abort_unless(in_array($campaign->status,['draft','preparing'],true),403);
        $outcome=$policies->execute($membership->organization_id,'campaign_edit',['campaign_id'=>$campaign->id,'dates'=>$this->dates($request)],
            $request->user(),$membership->center_id);

        return back()->with('ok',$outcome['pending'] ? 'أُرسل الطلب للموافقة.' : 'تم حفظ تواريخ الحملة.');
    }

    private function dates(Request $request): array
    {
        return $request->validate(['starts_on'=>'nullable|date_format:Y-m-d',
            'ends_on'=>['nullable','date_format:Y-m-d',Rule::when($request->filled('starts_on'),'after_or_equal:starts_on')]]);
    }
}
