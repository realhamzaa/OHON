<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Access\Models\Membership;
use App\Modules\Core\Models\Center;
use App\Support\Labels;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Organization managers look inside any center of THEIR organization (read only). */
class CenterViewController extends AdminController
{
    public function show(Request $r, Center $center)
    {
        $org = $this->allow($r, 'geo.manage');
        abort_unless($center->organization_id === $org, 404);

        $staff = Membership::with(['user', 'role'])->where('organization_id', $org)->where('center_id', $center->id)->get()->sortBy(fn ($m) => $m->user->name);
        $byStatus = DB::table('distribution_assignments as a')->join('entitlements as e', 'e.id', '=', 'a.entitlement_id')
            ->where('a.organization_id', $org)->where('a.center_id', $center->id)->selectRaw('e.status as s, count(*) as n')->groupBy('e.status')->pluck('n', 's')
            ->mapWithKeys(fn ($n, $s) => [Labels::get(Labels::ENTITLEMENT, $s) => $n]);
        $deliveries = DB::table('distribution_receipts')->where('organization_id', $org)->where('center_id', $center->id)->whereNull('cancelled_at')->count();
        $stock = DB::table('stock_batches as b')->join('stock_items as i', 'i.id', '=', 'b.stock_item_id')->join('warehouses as w', 'w.id', '=', 'b.warehouse_id')
            ->where('w.organization_id', $org)->where('w.center_id', $center->id)->where('b.status', 'ok')->groupBy('i.name', 'i.unit')
            ->selectRaw('i.name, i.unit, sum(b.quantity) as qty')->orderBy('i.name')->get();
        $activity = DB::table('audit_logs as a')->leftJoin('users as u', 'u.id', '=', 'a.user_id')->where('a.organization_id', $org)
            ->whereRaw('cast(a.new_values as text) like ?', ['%"center_id":"' . $center->id . '"%'])->orderByDesc('a.created_at')->limit(30)->get(['a.action', 'a.created_at', 'u.name as who']);

        return view('admin.geo.center', compact('center', 'staff', 'byStatus', 'deliveries', 'stock', 'activity'));
    }
}
