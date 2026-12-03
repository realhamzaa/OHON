<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Geo\Services\AddressService;
use App\Modules\Portal\Services\PortalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PortalRequestController extends AdminController
{
    public function __construct(private PortalService $svc) {}

    public function index(Request $r)
    {
        $org = $this->allow($r, 'portal.review');
        $status = in_array($r->query('status'), ['pending', 'approved', 'rejected'], true) ? $r->query('status') : 'pending';

        return view('admin.portal.index', ['rows' => DB::table('portal_requests')->where('organization_id', $org)->where('status', $status)->orderByDesc('created_at')->paginate(20)->withQueryString(),
            'status' => $status, 'mode' => PortalService::mode()]);
    }

    public function show(Request $r, string $request)
    {
        $org = $this->allow($r, 'portal.review');
        $row = DB::table('portal_requests')->where('id', $request)->where('organization_id', $org)->first();
        abort_unless($row, 404);
        $exists = DB::table('beneficiaries')->where('organization_id', $org)->where('national_id', $row->national_id)->whereNull('deleted_at')->exists();
        $areaId = $row->neighborhood_id ?: $row->city_id;

        return view('admin.portal.show', ['q' => $row, 'exists' => $exists, 'addressLabel' => app(AddressService::class)->label($areaId, $row->address_line)]);
    }

    public function approve(Request $r, string $request)
    {
        $org = $this->allow($r, 'portal.review');
        $this->svc->approve($org, $request, $r->user());

        return redirect()->route('admin.portal.index')->with('ok', 'تمت الموافقة وتطبيق الطلب على سجل المستفيد.');
    }

    public function reject(Request $r, string $request)
    {
        $org = $this->allow($r, 'portal.review');
        $d = $this->validateAr($r, ['reason' => 'required|string|max:500'], ['reason' => 'سبب الرفض']);
        $this->svc->reject($org, $request, $d['reason'], $r->user());

        return redirect()->route('admin.portal.index')->with('ok', 'تم رفض الطلب.');
    }
}
