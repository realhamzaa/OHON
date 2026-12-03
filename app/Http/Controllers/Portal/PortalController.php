<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Modules\Geo\Services\AddressService;
use App\Modules\Portal\Services\PortalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PortalController extends Controller
{
    public function __construct(private PortalService $svc) {}

    private function org(): string
    {
        return $this->svc->orgId() ?? abort(404);
    }

    public function home()
    {
        return view('portal.home', ['mode' => PortalService::mode()]);
    }

    public function form()
    {
        $org = $this->org();

        return view('portal.form', ['addr' => app(AddressService::class)->options($org), 'centers' => DB::table('centers')->where('organization_id', $org)->orderBy('name')->get(['name'])]);
    }

    public function submit(Request $r)
    {
        $org = $this->org();
        if ($r->filled('website')) { // honeypot: real people leave this hidden field empty
            return redirect()->route('portal.home');
        }
        $d = $r->validate([
            'type' => 'required|in:register,update',
            'national_id' => 'required|string|max:30',
            'full_name' => 'required|string|max:200',
            'phone' => 'required|string|max:30',
            'gender' => 'nullable|in:male,female',
            'date_of_birth' => 'nullable|date|before:tomorrow',
            'city_id' => 'nullable|uuid',
            'neighborhood_id' => 'nullable|uuid',
            'address_line' => 'nullable|string|max:500',
            'note' => 'nullable|string|max:1000',
        ], [
            'required' => 'حقل :attribute مطلوب.', 'max' => 'حقل :attribute طويل جداً.', 'in' => 'قيمة :attribute غير صالحة.', 'date' => 'تاريخ :attribute غير صالح.', 'before' => 'تاريخ :attribute غير منطقي.',
        ], ['type' => 'نوع الطلب', 'national_id' => 'رقم الهوية', 'full_name' => 'الاسم الكامل', 'phone' => 'رقم الهاتف', 'date_of_birth' => 'تاريخ الميلاد']);
        $code = $this->svc->submit($org, $d, PortalService::mode() === 'lan' ? 'lan' : 'portal', $r->ip());

        return view('portal.done', ['code' => $code]);
    }

    public function track(Request $r)
    {
        $res = null;
        $searched = false;
        if ($r->isMethod('post')) {
            $d = $r->validate(['code' => 'required|string|max:30', 'national_id' => 'required|string|max:30'], ['required' => 'حقل :attribute مطلوب.'], ['code' => 'رمز المتابعة', 'national_id' => 'رقم الهوية']);
            $res = $this->svc->track($d['code'], $d['national_id']);
            $searched = true;
        }

        return view('portal.track', ['res' => $res, 'searched' => $searched]);
    }

    public function me(Request $r)
    {
        $info = null;
        $searched = false;
        if ($r->isMethod('post')) {
            $d = $r->validate(['national_id' => 'required|string|max:30', 'phone' => 'required|string|max:30'], ['required' => 'حقل :attribute مطلوب.'], ['national_id' => 'رقم الهوية', 'phone' => 'رقم الهاتف']);
            $info = $this->svc->lookup($this->org(), $d['national_id'], $d['phone']);
            $searched = true;
        }

        return view('portal.me', ['info' => $info, 'searched' => $searched]);
    }
}
