<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Beneficiaries\Services\HouseholdService;
use App\Modules\Beneficiaries\Services\KinshipService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FamilyController extends AdminController
{
    public function create(Request $request, Beneficiary $beneficiary, HouseholdService $families)
    {
        $this->allow($request, 'households.manage');
        $this->own($request, $beneficiary);
        $family = $families->forBeneficiary($beneficiary, $request->user());

        return redirect()->route('admin.households.show', $family)->with('ok', 'تم حفظ الأسرة.');
    }

    public function member(Request $request, Beneficiary $beneficiary, \App\Modules\Beneficiaries\Services\HouseholdIntake $intake)
    {
        $this->allow($request, 'households.manage');
        $this->own($request, $beneficiary);
        $data = $intake->validate($request);
        DB::transaction(function () use ($request, $beneficiary, $intake, $data) {
            \App\Modules\Core\Models\Organization::whereKey($beneficiary->organization_id)->lockForUpdate()->firstOrFail();
            $family = $beneficiary->currentMembership()->first()?->household;
            if (!$family) {
                throw ValidationException::withMessages(['national_id' => __('أنشئ الأسرة أولًا.')]);
            }
            $intake->add($family, $data, $request->user());
        }, 3);

        return back()->with('ok', 'تمت إضافة العضو.');
    }

    public function kinship(Request $request, Beneficiary $beneficiary, KinshipService $kinships)
    {
        $org = $this->allow($request, 'households.manage');
        $this->own($request, $beneficiary);
        $data = $request->validate(['national_id' => 'required|string|max:30', 'kind' => 'required|in:father,mother,spouse,child_father,child_mother']);
        $relative = $this->findRelative($org, $data['national_id']);
        if (str_starts_with($data['kind'], 'child_')) {
            $kinships->link($relative, $beneficiary, substr($data['kind'], 6), $request->user());
        } else {
            $kinships->link($beneficiary, $relative, $data['kind'], $request->user());
        }

        return back()->with('ok', 'تم ربط صلة القرابة.');
    }

    private function findRelative(string $org, string $id): Beneficiary
    {
        return Beneficiary::where('organization_id', $org)->where('national_id', BeneficiaryService::normalizeNationalId($id))->first()
            ?? throw ValidationException::withMessages(['national_id' => 'لا يوجد مستفيد بهذا الرقم في المنظمة.']);
    }
}
