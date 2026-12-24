<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Access\Services\AccessService;
use App\Modules\Beneficiaries\Services\IntakePolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class IntakePolicyController extends AdminController
{
    public function edit(Request $request, IntakePolicy $policy)
    {
        $org = $this->allow($request, 'users.manage');

        return view('admin.intake.edit', ['required' => $policy->required($org)]);
    }

    public function save(Request $request, IntakePolicy $policy, AccessService $audit)
    {
        $org = $this->allow($request, 'users.manage');
        $data = $request->validate([
            'required' => ['sometimes', 'array'],
            'required.*' => ['distinct', Rule::in(array_keys(IntakePolicy::OPTIONAL))],
            'identity_digits' => ['nullable','integer', Rule::in([IntakePolicy::IDENTITY_DIGITS])],
        ]);
        $required = array_values(array_intersect(array_keys(IntakePolicy::OPTIONAL), $data['required'] ?? []));
        $settings = ['required'=>$required];
        DB::transaction(function () use ($org, $policy, $audit, $request, $settings) {
            DB::table('organizations')->where('id', $org)->lockForUpdate()->first();
            $old = ['required'=>$policy->required($org)];
            DB::table('organizations')->where('id', $org)->update(['intake_required_fields' => json_encode($settings)]);
            $audit->audit($request->user(), $org, 'intake.policy_updated', 'Organization', $org, $old, $settings);
        });

        return back()->with('ok', __('تم حفظ متطلبات البيانات.'));
    }
}
