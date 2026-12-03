<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Imports\Services\Csv;
use App\Modules\Imports\Services\ImportService;
use App\Modules\Imports\Services\SavedListService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ImportController extends AdminController
{
    public function __construct(private ImportService $svc, private SavedListService $lists) {}

    private function guard(Request $r): string
    {
        return $this->allow($r, 'imports.manage');
    }

    public function index(Request $r)
    {
        $org = $this->guard($r);

        return view('admin.imports.index', ['batches' => DB::table('import_batches')->where('organization_id', $org)->orderByDesc('created_at')->limit(50)->get()]);
    }

    public function template(Request $r)
    {
        $this->guard($r);

        return response($this->svc->template(), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="beneficiaries-template.csv"']);
    }

    public function upload(Request $r)
    {
        $org = $this->guard($r);
        $d = $this->validateAr($r, ['type' => 'required|in:beneficiaries,list', 'file' => 'required|file|max:5120'], ['file' => 'الملف']);
        $file = $r->file('file');
        $path = $file->storeAs('imports/' . $org, now()->format('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.csv', 'local');
        $id = $this->svc->preview($org, $d['type'], $file->getClientOriginalName(), $path, $r->user());

        return redirect()->route('admin.imports.show', $id);
    }

    public function show(Request $r, string $batch)
    {
        $org = $this->guard($r);
        $b = DB::table('import_batches')->where('id', $batch)->where('organization_id', $org)->first();
        abort_unless($b, 404);
        $rows = DB::table('import_rows')->where('import_batch_id', $b->id)->orderBy('line')->limit(1000)->get();

        return view('admin.imports.show', ['b' => $b, 'rows' => $rows, 'counts' => json_decode((string) $b->counts, true) ?: []]);
    }

    public function confirm(Request $r, string $batch)
    {
        $org = $this->guard($r);
        $update = (array) $r->input('update', []);
        if ($update !== []) {
            $this->allow($r, 'beneficiaries.manage'); // changing existing beneficiaries needs this too
        }
        $res = $this->svc->confirm($org, $batch, array_map('strval', $update), $r->user(), $r->input('list_name'));

        return redirect()->route('admin.imports.show', $batch)->with('ok', 'تم التنفيذ: ' . json_encode($res, JSON_UNESCAPED_UNICODE));
    }

    public function cancel(Request $r, string $batch)
    {
        $org = $this->guard($r);
        $this->svc->cancel($org, $batch, $r->user());

        return redirect()->route('admin.imports.index')->with('ok', 'تم إلغاء الاستيراد.');
    }

    public function errors(Request $r, string $batch)
    {
        $org = $this->guard($r);

        return response($this->svc->errorReport($org, $batch), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="import-errors.csv"']);
    }

    public function exportBeneficiaries(Request $r)
    {
        $org = $this->allow($r, 'beneficiaries.view');
        $q = DB::table('beneficiaries')->where('beneficiaries.organization_id', $org)->whereNull('beneficiaries.deleted_at');
        if ($area = $r->query('area_id')) {
            $q->whereIn('beneficiaries.id', DB::table('household_members')->join('household_addresses', 'household_addresses.household_id', '=', 'household_members.household_id')
                ->whereNull('household_members.left_at')->whereNull('household_addresses.valid_to')->where('household_addresses.area_id', $area)->select('household_members.beneficiary_id'));
        }
        $addr = app(\App\Modules\Geo\Services\AddressService::class)->effectiveMap($org);
        $rows = $q->orderBy('beneficiary_number')->get()->map(fn ($b) => [$b->beneficiary_number, $b->national_id, $b->full_name, $b->phone, $b->gender, $b->date_of_birth ? substr((string) $b->date_of_birth, 0, 10) : '', $b->is_active ? '1' : '0',
            $addr[$b->id]['city'] ?? '', $addr[$b->id]['neighborhood'] ?? '', $addr[$b->id]['landmark'] ?? '']);

        return $this->download('beneficiaries.csv', ['beneficiary_number', 'national_id', 'full_name', 'phone', 'gender', 'date_of_birth', 'is_active', 'city', 'neighborhood', 'landmark'], $rows);
    }

    public function exportCampaign(Request $r, string $campaign)
    {
        $org = $this->allow($r, 'campaigns.view');
        $c = DB::table('campaigns')->where('id', $campaign)->where('organization_id', $org)->first();
        abort_unless($c, 404);
        $q = DB::table('entitlement_items')->join('entitlements', 'entitlements.id', '=', 'entitlement_items.entitlement_id')->join('aid_types', 'aid_types.id', '=', 'entitlement_items.aid_type_id')
            ->leftJoin('distribution_assignments', 'distribution_assignments.entitlement_id', '=', 'entitlements.id')->leftJoin('centers', 'centers.id', '=', 'distribution_assignments.center_id')
            ->leftJoin('beneficiaries', 'beneficiaries.id', '=', 'entitlements.beneficiary_id')->leftJoin('households', 'households.id', '=', 'entitlements.household_id')
            ->where('entitlements.campaign_id', $c->id);
        if ($center = $r->query('center_id')) {
            $q->where('distribution_assignments.center_id', $center);
        }
        if ($status = $r->query('status')) {
            $q->where('entitlements.status', $status);
        }
        $rows = $q->orderBy('entitlements.created_at')->get(['beneficiaries.national_id as nid', 'beneficiaries.full_name as name', 'households.code as hcode', 'centers.name as center', 'entitlements.status as st',
            'aid_types.name as aid', 'entitlement_items.entitled_quantity as e', 'entitlement_items.delivered_quantity as d'])
            ->map(fn ($x) => [$x->nid, $x->name, $x->hcode, $x->center, $x->st, $x->aid, $x->e, $x->d, number_format((float) $x->e - (float) $x->d, 2, '.', '')]);

        return $this->download('campaign-' . $c->code . '.csv', ['national_id', 'name', 'household_code', 'center', 'status', 'aid_type', 'entitled', 'delivered', 'remaining'], $rows);
    }

    private function download(string $name, array $header, $rows)
    {
        return response(Csv::build($header, $rows), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="' . $name . '"']);
    }
}
