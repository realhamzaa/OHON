<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Models\HouseholdMember;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Beneficiaries\Services\HouseholdService;
use App\Modules\Geo\Models\Area;
use Illuminate\Http\Request;

class BeneficiaryController extends AdminController
{
    private const ATTR = ['full_name' => 'الاسم الكامل', 'national_id' => 'رقم الهوية', 'phone' => 'الهاتف', 'gender' => 'الجنس', 'date_of_birth' => 'تاريخ الميلاد'];

    public function index(Request $r)
    {
        $org = $this->allow($r, 'beneficiaries.view');
        $q = trim((string) $r->query('q'));
        $list = Beneficiary::where('organization_id', $org)
            ->when($q !== '', function ($w) use ($q) {
                $op = $this->ilike();
                $w->where(fn ($x) => $x->where('full_name', $op, "%{$q}%")->orWhere('national_id', 'like', "%{$q}%")->orWhere('beneficiary_number', $op, "%{$q}%"));
            })
            ->orderBy('beneficiary_number')->paginate(20)->withQueryString();

        return view('admin.beneficiaries.index', ['list' => $list, 'q' => $q]);
    }

    public function create(Request $r)
    {
        $this->allow($r, 'beneficiaries.manage');

        return view('admin.beneficiaries.form', ['b' => new Beneficiary()]);
    }

    public function store(Request $r, BeneficiaryService $svc)
    {
        $org = $this->allow($r, 'beneficiaries.manage');
        $data = $this->validateAr($r, $this->rules(), self::ATTR);
        $b = $svc->create($org, $data, $r->user()); // duplicate national ID -> validation error

        return redirect()->route('admin.beneficiaries.show', $b)->with('ok', 'تمت إضافة المستفيد.');
    }

    public function show(Request $r, Beneficiary $beneficiary)
    {
        $this->allow($r, 'beneficiaries.view');
        $this->own($r, $beneficiary);
        $membership = HouseholdMember::with('household')->where('beneficiary_id', $beneficiary->id)->whereNull('left_at')->first();
        $addr = app(HouseholdService::class)->effectiveAddress($beneficiary);

        return view('admin.beneficiaries.show', [
            'b' => $beneficiary,
            'membership' => $membership,
            'address' => $addr,
            'areaName' => ($addr['area_id'] ?? null) ? Area::find($addr['area_id'])?->name : null,
            'histories' => $beneficiary->histories()->orderByDesc('created_at')->get(),
        ]);
    }

    public function edit(Request $r, Beneficiary $beneficiary)
    {
        $this->allow($r, 'beneficiaries.manage');

        return view('admin.beneficiaries.form', ['b' => $this->own($r, $beneficiary)]);
    }

    public function update(Request $r, Beneficiary $beneficiary, BeneficiaryService $svc)
    {
        $this->allow($r, 'beneficiaries.manage');
        $this->own($r, $beneficiary);
        $data = $this->validateAr($r, $this->rules(), self::ATTR);
        $data['is_active'] = $r->boolean('is_active');
        $svc->update($beneficiary, $data, $r->user()); // old values go to history

        return redirect()->route('admin.beneficiaries.show', $beneficiary)->with('ok', 'تم الحفظ.');
    }

    private function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:200'],
            'national_id' => ['required', 'string', 'max:30'],
            'phone' => ['nullable', 'string', 'max:30'],
            'gender' => ['nullable', 'in:male,female'],
            'date_of_birth' => ['nullable', 'date', 'before:tomorrow'],
        ];
    }
}
