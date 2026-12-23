<?php

namespace App\Http\Controllers;

use App\Modules\Access\Models\Membership;
use Illuminate\Http\Request;

/** Choose which organization an admin works in (for users who belong to more than one). */
class OrgController extends Controller
{
    private function orgs(Request $r)
    {
        return Membership::with('organization')->where('user_id', $r->user()->id)->where('is_active', true)->whereNull('center_id')
            ->get()->unique('organization_id')->values();
    }

    public function select(Request $r)
    {
        $orgs = $this->orgs($r);
        abort_if($orgs->isEmpty(), 403);

        return view('org.select', ['orgs' => $orgs, 'current' => $r->session()->get('current_org_id')]);
    }

    public function switch(Request $r)
    {
        $d = $r->validate(['organization_id' => ['required', 'uuid']], [], ['organization_id' => 'المنظمة']);
        // The choice is accepted only when the signed-in user has an active organization-wide membership there.
        abort_unless($this->orgs($r)->contains('organization_id', $d['organization_id']), 403);
        $r->session()->put('current_org_id', $d['organization_id']);

        return redirect()->route('admin.dashboard')->with('ok', 'تم تبديل المنظمة.');
    }
}
