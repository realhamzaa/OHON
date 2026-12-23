<?php

namespace App\Http\Controllers\Incidents;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Services\AccessService;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Core\Services\CanonicalOrganization;
use App\Support\Home;
use App\Support\Labels;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class IncidentController extends Controller
{
    public const STEPS = ['new'=>['under_review','rejected'], 'under_review'=>['in_progress','resolved','rejected'],
        'in_progress'=>['under_review','resolved','rejected'], 'resolved'=>['in_progress','closed'], 'rejected'=>['closed'], 'closed'=>[]];

    public function __construct(private AccessService $access, private CanonicalOrganization $canonical) {}

    public function index(Request $request)
    {
        $org = $this->employee($request);
        $filter = $request->validate(['status'=>['nullable',Rule::in(array_keys(self::STEPS))]]);
        $rows = $this->visible($org,$request->user())->when(isset($filter['status']),fn ($query)=>$query->where('status',$filter['status']))
            ->orderByDesc('created_at')->orderBy('id')->simplePaginate(25)->withQueryString();

        return view('incidents.index',compact('rows'));
    }

    public function create(Request $request)
    {
        $org = $this->employee($request);
        $orgwide = Home::isOrgWide($request->user());
        $centers = DB::table('centers')->where('organization_id',$org)->whereNull('deleted_at')
            ->when(!$orgwide,fn ($q)=>$q->whereIn('id',$this->centers($org,$request->user())))->orderBy('name')->pluck('name','id');
        $campaigns = DB::table('campaigns')->where('organization_id',$org)->whereNull('deleted_at')
            ->when(!$orgwide,fn ($q)=>$q->whereIn('id',DB::table('distribution_assignments')->select('campaign_id')
                ->where('organization_id',$org)->whereIn('center_id',$centers->keys())))->orderBy('name')->pluck('name','id');

        return view('incidents.create',compact('centers','campaigns','orgwide'));
    }

    public function store(Request $request)
    {
        $org = $this->employee($request);
        $user = $request->user();
        $data = $request->validate([
            'title'=>'required|string|max:200', 'description'=>'required|string|max:8000',
            'category'=>['required',Rule::in(array_keys(Labels::INCIDENT_CATEGORIES))],
            'priority'=>['required',Rule::in(array_keys(Labels::INCIDENT_PRIORITY))],
            'center_id'=>['nullable','uuid',Rule::exists('centers','id')->where('organization_id',$org)->whereNull('deleted_at')],
            'campaign_id'=>['nullable','uuid',Rule::exists('campaigns','id')->where('organization_id',$org)->whereNull('deleted_at')],
            'national_id'=>'nullable|string|max:30', 'household_id'=>['nullable','uuid',Rule::exists('households','id')->where('organization_id',$org)->whereNull('deleted_at')],
            'attachment'=>'nullable|file|mimes:pdf,jpg,jpeg,png|extensions:pdf,jpg,jpeg,png|max:4096',
        ]);
        $center = $data['center_id'] ?? null;
        $campaign = $data['campaign_id'] ?? null;
        $isOrgWide = Home::isOrgWide($user);
        abort_if(!$isOrgWide && (!$center || !$this->centers($org,$user)->contains($center)),403);
        $person = empty($data['national_id']) ? null : Beneficiary::where('organization_id',$org)
            ->where('national_id',BeneficiaryService::normalizeNationalId($data['national_id']))->first();
        $household = $data['household_id'] ?? $person?->currentMembership()->value('household_id');
        if (!empty($data['national_id']) && !$person) {
            abort_unless($isOrgWide,403);
            throw ValidationException::withMessages(['national_id'=>'المستفيد غير موجود.']);
        }
        if ($person && !empty($data['household_id']) && $person->currentMembership()->value('household_id') !== $household) {
            throw ValidationException::withMessages(['household_id'=>'الأسرة المحددة لا تطابق عضوية المستفيد الحالية.']);
        }
        if (!$isOrgWide) {
            if ($campaign || $person || $household) {
                $assigned = DB::table('distribution_assignments as a')->join('entitlements as e','e.id','=','a.entitlement_id')
                    ->where('a.organization_id',$org)->where('a.center_id',$center)
                    ->when($campaign,fn ($q)=>$q->where('a.campaign_id',$campaign))
                    ->when($person || $household,fn ($q)=>$q->where(fn ($scope)=>$scope
                        ->when($person,fn ($x)=>$x->where('e.beneficiary_id',$person->id))
                        ->when($household,fn ($x)=>$x->orWhere('e.household_id',$household))));
                abort_unless($assigned->exists(),403);
            }
        } else {
            abort_if(($person || $household) && !$this->access->can($user,$org,'beneficiaries.view'),403);
            abort_if($campaign && !$this->access->can($user,$org,'campaigns.view'),403);
        }
        $id = (string) Str::uuid();
        $path = $request->file('attachment')?->store('incident-files/'.$id,'local');
        try {
            DB::transaction(function () use ($org,$user,$data,$id,$path,$center,$campaign,$person,$household) {
                DB::table('operation_incidents')->insert([
                    'id'=>$id,'organization_id'=>$org,'reporter_id'=>$user->id,'title'=>$data['title'],'description'=>$data['description'],
                    'category'=>$data['category'],'priority'=>$data['priority'],'center_id'=>$center,'campaign_id'=>$campaign,
                    'beneficiary_id'=>$person?->id,'household_id'=>$household,'attachment'=>$path,'created_at'=>now(),'updated_at'=>now(),
                ]);
                $this->event($org,$id,$user,'created',['status'=>'new']);
            });
        } catch (\Throwable $error) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }

        return redirect()->route('incidents.show',$id)->with('ok','تم إرسال البلاغ.');
    }

    public function show(Request $request,string $id)
    {
        $org = $this->employee($request);
        $incident = $this->visible($org,$request->user())->where('id',$id)->first() ?? abort(404);
        $manage = $this->manage($org,$request->user(),$incident);
        $events = DB::table('operation_incident_events as e')->leftJoin('users as u','u.id','=','e.actor_id')->where('e.incident_id',$id)
            ->when(!$manage,fn ($q)=>$q->whereNull('e.internal_note'))->orderByDesc('e.created_at')->orderByDesc('e.id')
            ->simplePaginate(20,['e.*','u.name as actor']);
        $assignees = $manage ? $this->assignees($org,$incident)->orderBy('users.name')->pluck('users.name','users.id') : collect();

        return view('incidents.show',compact('incident','manage','events','assignees'));
    }

    public function update(Request $request,string $id)
    {
        $org = $this->employee($request);
        $user = $request->user();
        $input = $request->validate([
            'status'=>['nullable',Rule::in(array_keys(self::STEPS))],
            'priority'=>['nullable',Rule::in(array_keys(Labels::INCIDENT_PRIORITY))],
            'assignee_id'=>'nullable|integer','resolution'=>'nullable|string|max:8000','internal_note'=>'nullable|string|max:5000',
        ]);
        DB::transaction(function () use ($org,$user,$id,$input) {
            $incident = $this->visible($org,$user)->where('id',$id)->lockForUpdate()->first() ?? abort(404);
            abort_unless($this->manage($org,$user,$incident),403);
            $changes = [];
            if (isset($input['status']) && $input['status'] !== $incident->status) {
                if (!in_array($input['status'],self::STEPS[$incident->status],true)) {
                    throw ValidationException::withMessages(['status'=>'انتقال حالة البلاغ غير متاح.']);
                }
                if (in_array($input['status'],['resolved','rejected','closed'],true) && empty($input['resolution']) && !$incident->resolution) {
                    throw ValidationException::withMessages(['resolution'=>'سجّل نتيجة البلاغ أو سبب القرار.']);
                }
                $changes['status'] = $input['status'];
            }
            if (array_key_exists('assignee_id',$input) && (int) $input['assignee_id'] !== (int) $incident->assignee_id) {
                if ($input['assignee_id'] && !$this->assignees($org,$incident)->where('users.id',$input['assignee_id'])->exists()) {
                    throw ValidationException::withMessages(['assignee_id'=>'الموظف المحدد غير متاح لهذا البلاغ.']);
                }
                $changes['assignee_id'] = $input['assignee_id'];
            }
            if (isset($input['priority']) && $input['priority'] !== $incident->priority) {
                $changes['priority'] = $input['priority'];
            }
            if (isset($input['resolution']) && $input['resolution'] !== $incident->resolution) {
                $changes['resolution'] = $input['resolution'];
            }
            if ($changes) {
                DB::table('operation_incidents')->where('id',$id)->update($changes + ['updated_at'=>now()]);
                $history = [];
                foreach ($changes as $key=>$value) {
                    $history[$key] = ['old'=>$incident->{$key},'new'=>$value];
                }
                $this->event($org,$id,$user,'updated',$history);
            }
            if (!empty($input['internal_note'])) {
                $this->event($org,$id,$user,'note',[], $input['internal_note']);
            }
        });

        return back()->with('ok','تم حفظ تغييرات البلاغ.');
    }

    public function attachment(Request $request,string $id)
    {
        $incident = $this->visible($this->employee($request),$request->user())->where('id',$id)->first() ?? abort(404);
        $path = $incident->attachment;
        abort_unless($path && str_starts_with($path,'incident-files/'.$id.'/') && Storage::disk('local')->exists($path),404);

        return Storage::disk('local')->download($path,'attachment.'.pathinfo($path,PATHINFO_EXTENSION),['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }

    private function employee(Request $request): string
    {
        $org = $this->canonical->get()?->id;
        abort_unless($org && Membership::where('organization_id',$org)->where('user_id',$request->user()->id)->where('is_active',true)->exists(),403);

        return $org;
    }

    private function centers(string $org,User $user)
    {
        return Membership::where('organization_id',$org)->where('user_id',$user->id)->where('is_active',true)->whereNotNull('center_id')->pluck('center_id');
    }

    private function visible(string $org,User $user)
    {
        $query = DB::table('operation_incidents')->where('organization_id',$org);
        if ($this->access->can($user,$org,'incidents.manage')) {
            return $query;
        }
        $centers = Home::centerMemberships($user)->pluck('center_id');

        return $query->where(fn ($q)=>$q->where('reporter_id',$user->id)->orWhere('assignee_id',$user->id)->orWhereIn('center_id',$centers));
    }

    private function manage(string $org,User $user,object $incident): bool
    {
        return $this->access->can($user,$org,'incidents.manage')
            || ($incident->center_id && $this->access->can($user,$org,'center.manage',$incident->center_id));
    }

    private function assignees(string $org,object $incident)
    {
        return DB::table('users')->where('users.is_active',true)->whereExists(fn ($query)=>$query->selectRaw('1')->from('memberships as m')
            ->whereColumn('m.user_id','users.id')->where('m.organization_id',$org)->where('m.is_active',true)
            ->where(fn ($scope)=>$scope->whereNull('m.center_id')->orWhere('m.center_id',$incident->center_id)));
    }

    private function event(string $org,string $id,User $user,string $action,array $changes,?string $note=null): void
    {
        DB::table('operation_incident_events')->insert(['id'=>(string) Str::uuid(),'incident_id'=>$id,'actor_id'=>$user->id,
            'action'=>$action,'changes'=>json_encode($changes,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),'internal_note'=>$note,'created_at'=>now()]);
        $this->access->audit($user,$org,'incident.'.$action,'OperationIncident',$id,null,['fields'=>array_keys($changes)]);
    }
}
