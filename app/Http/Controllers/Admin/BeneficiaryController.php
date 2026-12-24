<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Access\Services\AccessService;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Models\HouseholdMember;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Beneficiaries\Services\HouseholdService;
use App\Modules\Beneficiaries\Services\KinshipService;
use App\Modules\Beneficiaries\Services\RegistrySearch;
use App\Modules\Geo\Models\Area;
use App\Modules\Geo\Services\AddressService;
use App\Support\OperationalDate;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BeneficiaryController extends AdminController
{
    private const ATTR = ['full_name' => 'الاسم الكامل', 'full_name_ar' => 'الاسم بالعربية', 'full_name_en' => 'الاسم بالإنجليزية', 'national_id' => 'رقم الهوية', 'phone' => 'الهاتف', 'gender' => 'الجنس', 'date_of_birth' => 'تاريخ الميلاد', 'marital_status' => 'الحالة الاجتماعية'];

    public function index(Request $r, RegistrySearch $search)
    {
        $org = $this->allow($r, 'beneficiaries.view');
        $filters = $r->validate(['q' => 'nullable|string|max:200', 'field' => 'nullable|in:any,name,identity,number,phone,household,qr', 'area' => 'nullable|uuid']);
        $q = $filters['q'] ?? '';
        $field = $filters['field'] ?? 'any';
        $query = $search->query($org, $q, $field, $filters['area'] ?? null);
        $list = $search->order($query, $field)->simplePaginate(25)->withQueryString();
        $areas = Area::where('organization_id', $org)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'name_en']);

        return view('admin.beneficiaries.index', compact('list', 'q', 'field', 'areas'));
    }

    public function create(Request $r)
    {
        $this->allow($r, 'beneficiaries.manage');

        return view('admin.beneficiaries.form', ['b' => new Beneficiary] + $this->addressData($r));
    }

    public function store(Request $r, BeneficiaryService $svc)
    {
        $org = $this->allow($r, 'beneficiaries.manage');
        $data = $this->validateAr($r, $this->rules($r), self::ATTR);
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
            'canManageFamily' => app(AccessService::class)->can($r->user(), $beneficiary->organization_id, 'households.manage'),
            'familyHead' => $membership?->household?->currentMembers()->where('is_head', true)->with('beneficiary')->first(),
            'familyCount' => ($membership?->household?->currentMembers()->count() ?? 0) + ($membership?->household?->currentResidents()->count() ?? 0),
            'familyResidents' => $membership?->household?->currentResidents()->orderBy('created_at')->orderBy('id')->simplePaginate(15, ['*'], 'family_residents')->withQueryString(),
            'familyMembers' => $membership?->household?->currentMembers()->with('beneficiary')->orderByDesc('is_head')->orderBy('joined_at')->simplePaginate(15, ['*'], 'family_members')->withQueryString(),
            'familyAddress' => $membership?->household?->currentAddress()->with('area')->first(),
            'relatives' => app(KinshipService::class)->relatives($beneficiary),
            'children' => app(KinshipService::class)->children($beneficiary)->withQueryString(),
            'address' => $addr,
            'addressLabel' => app(AddressService::class)->label($addr['area_id'] ?? null, $addr['address_line'] ?? null),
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
        $addr = $this->addressInput($r, $org, $beneficiary);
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

        return [
            'geoNodes' => $svc->tree($org),
            'geoPath' => $svc->path($org, $b?->override_area_id),
        ];
    }

    /** Optional own address (overrides the household address). Blank means leave as is. */
    private function addressInput(Request $r, string $org, ?Beneficiary $existing = null): ?array
    {
        $r->validate(['geo_path' => 'nullable|array|max:50', 'geo_path.*' => 'nullable|uuid', 'city_id' => ['nullable', 'uuid'], 'neighborhood_id' => ['nullable', 'uuid'], 'address_line' => ['nullable', 'string', 'max:500']]);
        if (! array_filter($r->input('geo_path') ?? []) && ! $r->filled('city_id') && ! $r->filled('neighborhood_id') && ! $r->filled('address_line')) {
            return null;
        }
        $addresses = app(AddressService::class);
        $area = $addresses->resolvePath($org, $r->input('geo_path') ?? [])
            ?? $addresses->resolveArea($org, $r->input('city_id'), $r->input('neighborhood_id'))
            ?? $existing?->overrideArea;

        return ['area' => $area, 'line' => $r->filled('address_line') ? trim((string) $r->input('address_line')) : null];
    }

    private function saveAddress(Beneficiary $b, ?array $addr): void
    {
        if ($addr) {
            app(HouseholdService::class)->setOverride($b, $addr['area'], $addr['line']);
        }
    }

    private function rules(?Request $registration = null): array
    {
        $rules = [
            'full_name' => ['nullable', 'string', 'max:200'],
            'full_name_ar' => ['nullable', 'string', 'max:200'],
            'full_name_en' => ['nullable', 'string', 'max:200'],
            'national_id' => ['required', 'string', 'max:30'],
            'phone' => ['nullable', 'string', 'max:30'],
            'gender' => ['nullable', 'in:male,female'],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.OperationalDate::today()],
            'marital_status' => ['nullable', 'in:single,married,divorced,widowed'],
        ];
        if ($registration) {
            $legacy = $registration->has('full_name') && ! $registration->hasAny(['full_name_ar', 'full_name_en']);
            $rules[$legacy ? 'full_name' : 'full_name_ar'][] = Rule::requiredIf(
                fn () => ! $registration->anyFilled(['full_name', 'full_name_ar', 'full_name_en'])
            );
        }

        return $rules;
    }
}
