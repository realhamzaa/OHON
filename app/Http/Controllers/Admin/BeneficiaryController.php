<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Models\HouseholdMember;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Beneficiaries\Services\HouseholdService;
use App\Modules\Geo\Models\Area;
use App\Modules\Geo\Services\AddressService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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

        return view('admin.beneficiaries.form', ['b' => new Beneficiary()] + $this->addressData($r));
    }

    public function store(Request $r, BeneficiaryService $svc)
    {
        $org = $this->allow($r, 'beneficiaries.manage');
        $data = $this->validateAr($r, $this->rules(), self::ATTR);
        $addr = $this->addressInput($r, $org);
        $b = $svc->create($org, $data, $r->user()); // duplicate national ID -> validation error
        $this->saveAddress($b, $addr);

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
            'addrParts' => app(AddressService::class)->parts($addr['area_id'] ?? null),
            'histories' => $beneficiary->histories()->orderByDesc('created_at')->get(),
        ]);
    }

    public function edit(Request $r, Beneficiary $beneficiary)
    {
        $this->allow($r, 'beneficiaries.manage');

        return view('admin.beneficiaries.form', ['b' => $this->own($r, $beneficiary)] + $this->addressData($r, $beneficiary));
    }

    public function update(Request $r, Beneficiary $beneficiary, BeneficiaryService $svc)
    {
        $this->allow($r, 'beneficiaries.manage');
        $this->own($r, $beneficiary);
        $org = $this->allow($r, 'beneficiaries.manage');
        $addr = $this->addressInput($r, $org);
        $data = $this->validateAr($r, $this->rules(), self::ATTR);
        $data['is_active'] = $r->boolean('is_active');
        $svc->update($beneficiary, $data, $r->user()); // old values go to history
        $this->saveAddress($beneficiary, $addr);

        return redirect()->route('admin.beneficiaries.show', $beneficiary)->with('ok', 'تم الحفظ.');
    }

    private function addressData(Request $r, ?Beneficiary $b = null): array
    {
        $org = $this->orgId($r);
        $svc = app(AddressService::class);
        $p = ['city' => null, 'neighborhood' => null];
        $cityId = $nbhId = null;
        if ($b && $b->override_area_id) {
            $area = Area::find($b->override_area_id);
            if ($area && $area->level !== 'city' && $area->parent_id) {
                $cityId = $area->parent_id;
                $nbhId = $area->id;
            } else {
                $cityId = $area?->id;
            }
        }

        return ['addrOptions' => $svc->options($org), 'centers' => DB::table('centers')->where('organization_id', $org)->orderBy('name')->get(['name']), 'cityId' => $cityId, 'nbhId' => $nbhId];
    }

    /** Optional own address (overrides the household address). Blank means leave as is. */
    private function addressInput(Request $r, string $org): ?array
    {
        $r->validate(['city_id' => ['nullable', 'uuid'], 'neighborhood_id' => ['nullable', 'uuid'], 'address_line' => ['nullable', 'string', 'max:500']]);
        if (! $r->filled('city_id') && ! $r->filled('neighborhood_id') && ! $r->filled('address_line')) {
            return null;
        }
        $area = app(AddressService::class)->resolveArea($org, $r->input('city_id'), $r->input('neighborhood_id'));

        return ['area' => $area, 'line' => $r->filled('address_line') ? trim((string) $r->input('address_line')) : null];
    }

    private function saveAddress(Beneficiary $b, ?array $addr): void
    {
        if ($addr) {
            app(HouseholdService::class)->setOverride($b, $addr['area'], $addr['line']);
        }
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
