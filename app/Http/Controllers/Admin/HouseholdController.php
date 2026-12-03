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
        $list = Household::where('organization_id', $org)->withCount('currentMembers')
            ->when($q !== '', fn ($w) => $w->where('code', $this->ilike(), "%{$q}%"))
            ->orderBy('code')->paginate(20)->withQueryString();

        return view('admin.households.index', ['list' => $list, 'q' => $q]);
    }

    public function store(Request $r)
    {
        $org = $this->allow($r, 'households.manage');
        $data = $this->validateAr($r, ['code' => ['required', 'string', 'max:50', Rule::unique('households', 'code')->where('organization_id', $org)]], ['code' => 'رمز الأسرة']);
        $h = $this->svc->create($org, $data['code']);

        return redirect()->route('admin.households.show', $h)->with('ok', 'تمت إضافة الأسرة.');
    }

    public function show(Request $r, Household $household)
    {
        $org = $this->allow($r, 'beneficiaries.view');
        $this->own($r, $household);

        return view('admin.households.show', [
            'h' => $household,
            'members' => HouseholdMember::with('beneficiary')->where('household_id', $household->id)->whereNull('left_at')->orderByDesc('is_head')->get(),
            'past' => HouseholdMember::with('beneficiary')->where('household_id', $household->id)->whereNotNull('left_at')->orderByDesc('left_at')->get(),
            'addresses' => $household->addresses()->with('area')->orderByDesc('valid_from')->get(),
            'areas' => Area::where('organization_id', $org)->where('is_active', true)->orderBy('name')->get(),
            'addr' => app(AddressService::class),
            'addrOptions' => app(AddressService::class)->options($org),
            'centers' => \Illuminate\Support\Facades\DB::table('centers')->where('organization_id', $org)->orderBy('name')->get(['name']),
        ]);
    }

    /** Add a member by national ID. If the person is in another household they are transferred (history kept). */
    public function addMember(Request $r, Household $household)
    {
        $org = $this->allow($r, 'households.manage');
        $this->own($r, $household);
        $data = $this->validateAr($r, [
            'national_id' => ['required', 'string', 'max:30'],
            'relationship' => ['nullable', 'string', 'max:50'],
        ], ['national_id' => 'رقم الهوية', 'relationship' => 'صلة القرابة']);

        $b = Beneficiary::where('organization_id', $org)->where('national_id', BeneficiaryService::normalizeNationalId($data['national_id']))->first();
        if (! $b) {
            throw ValidationException::withMessages(['national_id' => 'لا يوجد مستفيد بهذا الرقم في المنظمة. أضفه أولاً من صفحة المستفيدين.']);
        }
        $current = HouseholdMember::where('beneficiary_id', $b->id)->whereNull('left_at')->first();
        if ($current && $current->household_id === $household->id) {
            throw ValidationException::withMessages(['national_id' => 'هذا المستفيد عضو في هذه الأسرة أصلاً.']);
        }
        if ($current) {
            $this->svc->transfer($b, $household, $r->user());
        } else {
            $this->svc->addMember($household, $b, false, $data['relationship'] ?? null, $r->user());
        }
        if ($r->boolean('head')) {
            $this->svc->setHead($household, $b, $r->user());
        }

        return back()->with('ok', $current ? 'تم نقل المستفيد إلى هذه الأسرة (السجل السابق محفوظ).' : 'تمت إضافة العضو.');
    }

    public function removeMember(Request $r, Household $household, Beneficiary $beneficiary)
    {
        $this->allow($r, 'households.manage');
        $this->own($r, $household);
        $this->own($r, $beneficiary);
        abort_unless(HouseholdMember::where('household_id', $household->id)->where('beneficiary_id', $beneficiary->id)->whereNull('left_at')->exists(), 404);
        $this->svc->removeMember($beneficiary, $r->user());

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
            'city_id' => ['nullable', 'uuid'],
            'neighborhood_id' => ['nullable', 'uuid'],
            'area_id' => ['nullable', 'uuid'],
            'address_line' => ['nullable', 'string', 'max:500'],
        ], ['city_id' => 'المدينة', 'neighborhood_id' => 'الحي', 'area_id' => 'المنطقة', 'address_line' => 'أقرب معلم']);
        $area = app(AddressService::class)->resolveArea($org, $data['city_id'] ?? null, $data['neighborhood_id'] ?? null, $data['area_id'] ?? null);
        if (! $area && empty($data['address_line'])) {
            throw ValidationException::withMessages(['area_id' => 'اختر المدينة أو اكتب أقرب معلم.']);
        }
        $this->svc->changeAddress($household, $area, $data['address_line'] ?? null, $r->user());

        return back()->with('ok', 'تم تغيير العنوان (العنوان السابق محفوظ في السجل).');
    }
}
