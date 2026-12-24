<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Beneficiaries\Models\HouseholdMember;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Beneficiaries\Services\HouseholdService;
use App\Modules\Geo\Models\Area;
use App\Modules\Geo\Services\AddressService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class HouseholdController extends AdminController
{
    public function __construct(private HouseholdService $svc) {}

    public function index(Request $r)
    {
        $org = $this->allow($r, 'beneficiaries.view');
        $q = trim((string) $r->query('q'));
        $list = Household::where('organization_id', $org)->withCount(['currentMembers','currentResidents'])->with('headMembership.beneficiary')
            ->when($q !== '', fn ($w) => $w->where(fn ($match) => $match
                ->where('code', $this->ilike(), "%{$q}%")
                ->orWhere('name', $this->ilike(), "%{$q}%")
                ->orWhereHas('headMembership.beneficiary', fn ($person) => $person
                    ->where('full_name', $this->ilike(), "%{$q}%")
                    ->orWhere('full_name_ar', $this->ilike(), "%{$q}%")
                    ->orWhere('full_name_en', $this->ilike(), "%{$q}%"))
                ->orWhereHas('currentResidents', fn ($person) => $person->where(fn ($names) => $names
                    ->where('name', $this->ilike(), "%{$q}%")->orWhere('name_ar', $this->ilike(), "%{$q}%")
                    ->orWhere('name_en', $this->ilike(), "%{$q}%")->orWhere('national_id', $this->ilike(), "%{$q}%")))))
            ->orderBy('code')->paginate(20)->withQueryString();

        return view('admin.households.index', ['list' => $list, 'q' => $q, 'canManage' => app(\App\Modules\Access\Services\AccessService::class)->can($r->user(), $org, 'households.manage')]);
    }

    public function registration(Request $request)
    {
        $this->allow($request, 'households.manage');

        return redirect()->route('admin.beneficiaries.index');
    }

    public function people(Request $request, \App\Modules\Beneficiaries\Services\RegistrySearch $search)
    {
        $organization = $this->allow($request, 'households.manage');
        $data = $request->validate(['q' => 'required|string|min:2|max:200']);
        $people = $search->query($organization, $data['q'])->orderBy('beneficiary_number')->limit(15)
            ->get(['id', 'full_name', 'full_name_ar', 'full_name_en', 'beneficiary_number', 'national_id']);
        $memberships = HouseholdMember::where('organization_id', $organization)->whereNull('left_at')
            ->whereIn('beneficiary_id', $people->modelKeys())->with('household:id,code')->get()->keyBy('beneficiary_id');

        return response()->json($people->map(fn ($person) => $person->only(['id', 'full_name', 'full_name_ar', 'full_name_en', 'beneficiary_number', 'national_id'])
            + ['display_name' => $person->displayName(), 'household' => $memberships->get($person->id)?->household?->code]));
    }

    public function register(Request $request, \App\Modules\Beneficiaries\Services\HouseholdRegistration $registration)
    {
        $organization = $this->allow($request, 'households.manage');
        $data = $this->validateAr($request, [
            'code' => ['nullable', 'string', 'max:50', Rule::unique('households', 'code')->where('organization_id', $organization)],
            'name' => 'nullable|string|max:200',
            'phone' => 'nullable|string|max:30',
            'area_id' => ['required', 'uuid', Rule::exists('areas', 'id')->where('organization_id', $organization)->where('is_active', true)],
            'address_line' => 'nullable|string|max:500',
            'members' => 'required|array|min:1|max:60',
            'members.*.kind' => 'required|in:existing,new',
            'members.*.id' => 'nullable|required_if:members.*.kind,existing|uuid',
            'members.*.full_name' => 'nullable|string|max:200',
            'members.*.full_name_ar' => 'nullable|string|max:200',
            'members.*.full_name_en' => 'nullable|string|max:200',
            'members.*.national_id' => 'nullable|required_if:members.*.kind,new|string|max:30',
            'members.*.phone' => 'nullable|string|max:30',
            'members.*.relationship' => 'nullable|string|max:50',
            'members.*.override_area_id' => ['nullable', 'uuid', Rule::exists('areas', 'id')->where('organization_id', $organization)->where('is_active', true)],
            'members.*.override_address_line' => 'nullable|string|max:500',
            'head' => 'required|integer|min:0',
        ], ['code' => 'مرجع الأسرة', 'area_id' => 'المنطقة', 'members' => 'الأفراد', 'head' => 'رب الأسرة']);
        if (! array_key_exists($data['head'], $data['members'])) {
            throw ValidationException::withMessages(['head' => 'اختر رب الأسرة من الأفراد المسجّلين.']);
        }
        if (in_array('new', array_column($data['members'], 'kind'), true)) {
            $this->allow($request, 'beneficiaries.manage');
        }
        $household = $registration->create($organization, $data, $request->user());

        return redirect()->route('admin.households.show', $household)->with('ok', 'تم تسجيل الأسرة وأفرادها.');
    }

    public function store(Request $r)
    {
        $org = $this->allow($r, 'households.manage');
        $data = $this->validateAr($r, ['code' => ['nullable', 'string', 'max:50', Rule::unique('households', 'code')->where('organization_id', $org)]], ['code' => 'رمز الأسرة']);
        $h = $this->svc->create($org, $data['code'] ?? null);

        return redirect()->route('admin.households.show', $h)->with('ok', 'تمت إضافة الأسرة.');
    }

    public function update(Request $r, Household $household)
    {
        $org = $this->allow($r, 'households.manage');
        $this->own($r, $household);
        $data = $this->validateAr($r, [
            'code' => ['sometimes', 'required', 'string', 'max:50', Rule::unique('households', 'code')->where('organization_id', $org)->ignore($household)],
            'name' => 'nullable|string|max:200',
            'phone' => 'nullable|string|max:30',
        ]);
        $household->update($data);

        return back()->with('ok', 'تم تحديث بيانات الأسرة.');
    }

    public function show(Request $r, Household $household)
    {
        $org = $this->allow($r, 'beneficiaries.view');
        $this->own($r, $household);

        return view('admin.households.show', [
            'h' => $household,
            'canManage' => app(\App\Modules\Access\Services\AccessService::class)->can($r->user(), $org, 'households.manage'),
            'currentAddress' => $household->currentAddress()->with('area')->first(),
            'entitlements' => \Illuminate\Support\Facades\DB::table('entitlements as e')->join('campaigns as c', 'c.id', '=', 'e.campaign_id')
                ->where('e.organization_id', $org)->where('c.organization_id', $org)->where('e.household_id', $household->id)
                ->orderByDesc('e.created_at')->orderBy('e.id')->simplePaginate(15, ['c.name', 'e.status', 'e.created_at'], 'entitlements')->withQueryString(),
            'deliveries' => \Illuminate\Support\Facades\DB::table('distribution_receipts as d')->join('entitlements as e', 'e.id', '=', 'd.entitlement_id')
                ->join('campaigns as c', 'c.id', '=', 'd.campaign_id')->where('d.organization_id', $org)
                ->where('e.organization_id', $org)->where('c.organization_id', $org)->where('e.household_id', $household->id)
                ->orderByDesc('d.created_at')->orderBy('d.id')->simplePaginate(15, ['c.name', 'd.recipient_name', 'd.created_at', 'd.cancelled_at'], 'deliveries')->withQueryString(),
            'residents' => $household->currentResidents()->orderBy('name')->get(),
            'formerResidents' => $household->residents()->whereNotNull('left_at')->orderByDesc('left_at')->limit(30)->get(),
            'members' => HouseholdMember::where('household_id', $household->id)->with(['beneficiary.overrideArea'])->whereNull('left_at')->orderByDesc('is_head')->get(),
            'past' => HouseholdMember::with('beneficiary')->where('household_id', $household->id)->whereNotNull('left_at')->orderByDesc('left_at')->orderBy('id')->simplePaginate(15, ['*'], 'past')->withQueryString(),
            'addresses' => $household->addresses()->with('area')->orderByDesc('valid_from')->orderBy('id')->simplePaginate(15, ['*'], 'addresses')->withQueryString(),
            'areas' => Area::where('organization_id', $org)->where('is_active', true)->orderBy('name')->get(),
            'addr' => app(AddressService::class),
            'addrOptions' => app(AddressService::class)->options($org),
            'centers' => \Illuminate\Support\Facades\DB::table('centers')->where('organization_id', $org)->orderBy('name')->get(['name']),
        ]);
    }

    public function addMember(Request $request, Household $household, \App\Modules\Beneficiaries\Services\HouseholdIntake $intake)
    {
        $this->allow($request, 'households.manage');
        $this->own($request, $household);
        $data = $intake->validate($request);
        $intake->add($household, $data, $request->user(), allowTransfer: true);

        return back()->with('ok', 'تم حفظ عضو الأسرة.');
    }

    public function removeResident(Request $request, Household $household, string $resident, \App\Modules\Beneficiaries\Services\HouseholdIntake $intake)
    {
        $this->allow($request, 'households.manage');
        $this->own($request, $household);
        $intake->remove($household, $resident, $request->user());

        return back()->with('ok', 'تم حفظ عضو الأسرة.');
    }

    public function removeMember(Request $r, Household $household, Beneficiary $beneficiary)
    {
        $this->allow($r, 'households.manage');
        $this->own($r, $household);
        $this->own($r, $beneficiary);
        abort_unless(HouseholdMember::where('household_id', $household->id)->where('beneficiary_id', $beneficiary->id)->whereNull('left_at')->exists(), 404);
        $this->svc->removeMember($beneficiary, $r->user(), $household->id);

        return back()->with('ok', 'تمت إزالة العضو (السجل محفوظ).');
    }

    public function setHead(Request $r, Household $household, Beneficiary $beneficiary)
    {
        $this->allow($r, 'households.manage');
        $this->own($r, $household);
        $this->own($r, $beneficiary);
        $this->svc->setHead($household, $beneficiary, $r->user());

        return back()->with('ok', 'تم تعيين رب الأسرة.');
    }

    public function changeAddress(Request $r, Household $household)
    {
        $org = $this->allow($r, 'households.manage');
        $this->own($r, $household);
        $data = $this->validateAr($r, [
            'geo_path' => 'nullable|array|max:50', 'geo_path.*' => 'nullable|uuid',
            'city_id' => ['nullable', 'uuid'],
            'neighborhood_id' => ['nullable', 'uuid'],
            'area_id' => ['nullable', 'uuid'],
            'address_line' => ['nullable', 'string', 'max:500'],
        ], ['city_id' => 'المدينة', 'neighborhood_id' => 'الحي', 'area_id' => 'المنطقة', 'address_line' => 'أقرب معلم']);
        $addresses = app(AddressService::class);
        $area = $addresses->resolvePath($org, $data['geo_path'] ?? []) ?? $addresses->resolveArea($org, $data['city_id'] ?? null, $data['neighborhood_id'] ?? null, $data['area_id'] ?? null);
        if (! $area && empty($data['address_line'])) {
            throw ValidationException::withMessages(['area_id' => 'اختر المدينة أو اكتب أقرب معلم.']);
        }
        $this->svc->changeAddress($household, $area, $data['address_line'] ?? null, $r->user());

        return back()->with('ok', 'تم تغيير العنوان (العنوان السابق محفوظ في السجل).');
    }
}
