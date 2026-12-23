<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Geo\Services\AddressService;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Forms\BeneficiaryRegistration;
use App\Modules\Portal\Services\PortalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PortalRequestController extends AdminController
{
    public function __construct(private PortalService $svc) {}

    public function index(Request $r)
    {
        $org = $this->allow($r, 'portal.review');
        $filters = $r->validate(['status'=>'nullable|in:pending,approved,rejected','form'=>'nullable|uuid',
            'type'=>'nullable|in:register,update','q'=>'nullable|string|max:120']);
        $status = $filters['status'] ?? 'pending';
        $term = mb_strtolower(trim($filters['q'] ?? ''));
        $like = '%'.str_replace(['!','%','_'],['!!','!%','!_'],$term).'%';
        $rows = DB::table('portal_requests')->where('organization_id',$org)->where('status',$status)
            ->when(isset($filters['form']), fn ($q) => $q->where('form_id',$filters['form']))
            ->when(isset($filters['type']), fn ($q) => $q->where('type',$filters['type']))
            ->when($term !== '', fn ($q) => $q->where(fn ($match) => $match
                ->whereRaw("lower(full_name) like ? escape '!'",[$like])->orWhereRaw("lower(national_id) like ? escape '!'",[$like])))
            ->orderByDesc('created_at')->orderBy('id')->paginate(20)->withQueryString();

        return view('admin.portal.index',compact('rows','status','filters') + ['mode'=>PortalService::mode()]);
    }

    public function show(Request $r, string $request)
    {
        $org = $this->allow($r, 'portal.review');
        $row = DB::table('portal_requests')->where('id', $request)->where('organization_id', $org)->first();
        abort_unless($row, 404);
        $person = Beneficiary::where('organization_id',$org)->where('national_id',$row->national_id)->first();
        $registration = app(BeneficiaryRegistration::class);
        $proposal = json_decode($row->registration_data ?? 'null',true);
        $previous = json_decode($row->registration_baseline ?? 'null',true) ?? ($person ? $registration->snapshot($person) : []);
        $stale = $row->type === 'update' && $row->form_id && $row->status === 'pending'
            && (!$person || !$person->is_active || !$row->baseline_digest || !hash_equals($row->baseline_digest,$registration->fingerprint($person)));
        $addresses = app(AddressService::class);
        $reviewer = $row->reviewed_by ? DB::table('users')->where('id',$row->reviewed_by)->value('name') : null;

        return response()->view('admin.portal.show', [
            'q'=>$row,'exists'=>$person !== null,'addressLabel'=>$addresses->label($row->neighborhood_id ?: $row->city_id,$row->address_line),
            'proposal'=>$proposal,'previous'=>$previous,'addresses'=>$addresses,'stale'=>$stale,'reviewer'=>$reviewer,
        ], headers: ['Cache-Control'=>'private, no-store']);
    }

    public function approve(Request $r, string $request)
    {
        $org = $this->allow($r, 'portal.review');
        $data = $r->validate(['manual_review'=>'sometimes|accepted','reason'=>'required_with:manual_review|nullable|string|max:500']);
        $this->svc->approve($org,$request,$r->user(),$data['reason'] ?? null,$r->boolean('manual_review'));

        return redirect()->route('admin.portal.index')->with('ok', 'تمت الموافقة وتطبيق الطلب على سجل المستفيد.');
    }

    public function reject(Request $r, string $request)
    {
        $org = $this->allow($r, 'portal.review');
        $d = $this->validateAr($r, ['reason' => 'required|string|max:500'], ['reason' => 'سبب الرفض']);
        $this->svc->reject($org, $request, $d['reason'], $r->user());

        return redirect()->route('admin.portal.index')->with('ok', 'تم رفض الطلب.');
    }
}
