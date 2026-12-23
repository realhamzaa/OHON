<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Access\Services\AccessService;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Imports\Services\FamilyWorkbook;
use App\Modules\Imports\Services\ImportService;
use App\Modules\Imports\Services\WorkbookRepair;
use App\Modules\Imports\Services\SavedListService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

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

        $batches = DB::table('import_batches')->where('organization_id', $org)->orderByDesc('created_at')->orderBy('id')
            ->simplePaginate(25, ['*'], 'imports')->withQueryString();
        $exports = DB::table('audit_logs as audit')->leftJoin('users', 'users.id', '=', 'audit.user_id')
            ->where('audit.organization_id', $org)->where('audit.action', 'export.requested')
            ->orderByDesc('audit.created_at')->orderBy('audit.id')
            ->simplePaginate(15, ['audit.created_at', 'audit.new_values', 'users.name as actor'], 'exports')->withQueryString();

        return view('admin.imports.index', compact('batches', 'exports'));
    }

    public function template(Request $r)
    {
        $this->guard($r);

        return response($this->svc->template(), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="beneficiaries-template.csv"']);
    }

    public function workbook(Request $request)
    {
        $organization = $this->guard($request);
        $english = app()->isLocale('en');

        return response()->streamDownload(function () use ($english, $organization) {
            $path = tempnam(sys_get_temp_dir(), 'ohon-template-');
            try {
                \App\Modules\Imports\Services\FamilyWorkbook::writeTemplate($path, $english, $organization);
                readfile($path);
            } finally {
                unlink($path);
            }
        }, 'ohon-beneficiaries.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function upload(Request $r)
    {
        $org = $this->guard($r);
        $d = $this->validateAr($r, ['type' => 'required|in:beneficiaries,list', 'file' => 'required|file|extensions:csv,xlsx|max:25600'], ['file' => 'الملف']);
        $file = $r->file('file');
        $extension = strtolower($file->getClientOriginalExtension());
        $path = $file->storeAs('imports/' . $org, now()->format('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $extension, 'local');
        $id = $extension === 'xlsx' || $file->getSize() > 262144
            ? $this->svc->queuePreview($org, $d['type'], $file->getClientOriginalName(), $path, $r->user())
            : $this->svc->preview($org, $d['type'], $file->getClientOriginalName(), $path, $r->user());

        return redirect()->route('admin.imports.show', $id);
    }

    public function show(Request $r, string $batch)
    {
        $org = $this->guard($r);
        $b = DB::table('import_batches')->where('id', $batch)->where('organization_id', $org)->first();
        abort_unless($b, 404);
        $statuses = ['new','exists_same','exists_diff','duplicate_in_file','invalid','needs_repair','review_match','ignored','matched','unmatched'];
        $filter = $r->validate(['status'=>['nullable',Rule::in($statuses)]])['status'] ?? null;
        $rows = DB::table('import_rows')->where('import_batch_id', $b->id)
            ->when($filter, fn ($query) => $query->where('status', $filter))->orderBy('line')->simplePaginate(100)->withQueryString();
        $access = app(AccessService::class);
        $canView = $access->can($r->user(), $org, 'beneficiaries.view');
        $canDecide = $canView && $access->can($r->user(), $org, 'beneficiaries.manage');
        $candidates = collect();
        if ($canView) {
            $ids = $rows->getCollection()->flatMap(static function ($row) {
                $data = json_decode((string) $row->data, true);
                return array_column(array_filter($data['matches'] ?? [], static fn ($match) => $match['level'] !== 'name_only'), 'id');
            })->unique()->values();
            $candidates = Beneficiary::where('organization_id', $org)->whereKey($ids->all())
                ->get(['id','national_id','full_name','full_name_ar','full_name_en','date_of_birth','gender','phone'])->keyBy('id');
        }

        return view('admin.imports.show', ['b' => $b, 'rows' => $rows, 'counts' => json_decode((string) $b->counts, true) ?: [],
            'filter'=>$filter, 'canView'=>$canView, 'canDecide'=>$canDecide, 'candidates'=>$candidates]);
    }

    public function review(Request $request, string $batch)
    {
        $org = $this->guard($request);
        $data = $request->validate([
            'action' => 'required|in:recheck,date_order,edit,choose_date,skip,restore,short_name,distinct',
            'row' => 'required_if:action,edit,choose_date,skip,restore,short_name,distinct|nullable|uuid',
            'field' => ['required_if:action,edit', 'nullable', Rule::in(WorkbookRepair::EDITABLE)],
            'value' => 'required_if:action,choose_date|nullable|string|max:500',
            'date_order' => 'required_if:action,date_order|nullable|in:dmy,mdy',
            'reason' => 'required_if:action,distinct,short_name|nullable|string|max:500',
        ]);
        if ($data['action'] === 'distinct') {
            $this->allow($request, 'beneficiaries.view');
            $this->allow($request, 'beneficiaries.manage');
        }
        $record = DB::table('import_batches')->where('id', $batch)->where('organization_id', $org)->first();
        abort_unless($record, 404);
        $rows = array_sum(array_filter(json_decode((string) $record->counts, true) ?: [], 'is_int'));
        if ($rows > 1500) {
            $this->svc->queueReview($org, $batch, $data, $request->user());
        } else {
            $this->svc->review($org, $batch, $data, $request->user());
        }

        return redirect()->route('admin.imports.show', $batch);
    }

    public function repaired(Request $request, string $batch)
    {
        $org = $this->guard($request);
        $record = DB::table('import_batches')->where('id', $batch)->where('organization_id', $org)->first();
        abort_unless($record && $record->type === 'beneficiaries' && in_array($record->status, ['preview','confirmed'], true), 404);
        $counts = json_decode((string) $record->counts, true) ?: [];
        if (array_sum(array_filter($counts, 'is_int')) > 1500) {
            return view('admin.imports.queue-export', ['scope'=>'import-repaired', 'filters'=>['batch_id'=>$batch,'format'=>'xlsx']]);
        }
        $english = app()->isLocale('en');
        return response()->streamDownload(fn () => $this->svc->exportRepaired($batch, $english), 'ohon-repaired.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'private, no-store',
        ]);
    }

    public function confirm(Request $r, string $batch)
    {
        $org = $this->guard($r);
        $input = $r->validate(['update' => 'nullable|array|max:100000', 'update_json' => 'nullable|json|max:4000000', 'review_revision' => 'nullable|uuid']);
        $update = isset($input['update_json']) ? json_decode($input['update_json'], true) : ($input['update'] ?? []);
        $update = validator(['rows' => $update], [
            'rows' => 'array|max:100000', 'rows.*' => 'required|uuid',
        ])->validate()['rows'];
        if ($update !== []) {
            $this->allow($r, 'beneficiaries.view');
            $this->allow($r, 'beneficiaries.manage');
        }
        $record = DB::table('import_batches')->where('id', $batch)->where('organization_id', $org)->first();
        abort_unless($record, 404);
        $counts = json_decode((string) $record->counts, true) ?: [];
        $rows = array_sum(array_filter($counts, 'is_int'));
        $name = $r->validate(['list_name' => 'nullable|string|max:150'])['list_name'] ?? null;
        $revision = $r->exists('review_revision') ? ($input['review_revision'] ?? '') : null;
        if ($rows > 1500 && $this->svc->queueConfirmation($org, $batch, $update, $r->user(), $name, $revision)) {
            return redirect()->route('admin.imports.show', $batch);
        }
        $res = $this->svc->confirm($org, $batch, $update, $r->user(), $name, revision: $revision);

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

        return app(\App\Modules\Imports\Services\ExportData::class)->send($org, 'import-errors', ['batch_id' => $batch], $r->user());
    }

    public function exportBeneficiaries(Request $r, \App\Modules\Imports\Services\ExportData $data)
    {
        $org = $this->allow($r, 'beneficiaries.view');
        $filters = $r->validate(['area_id' => 'nullable|uuid', 'format' => 'nullable|in:csv,xlsx']);

        return $this->immediateExport($r, $data, $org, 'beneficiaries', $filters);
    }

    public function exportCampaign(Request $r, string $campaign, \App\Modules\Imports\Services\ExportData $data)
    {
        $org = $this->allow($r, 'campaigns.view');
        $filters = $r->validate(['format' => 'nullable|in:csv,xlsx', 'center_id' => 'nullable|uuid', 'status' => 'nullable|string|max:24']);
        $filters['campaign_id'] = $campaign;

        return $this->immediateExport($r, $data, $org, 'campaign', $filters);
    }

    private function immediateExport(Request $r, \App\Modules\Imports\Services\ExportData $data, string $org, string $scope, array $filters)
    {
        app(\App\Modules\Access\Services\AccessService::class)->audit($r->user(), $org, 'export.requested',
            $scope === 'campaign' ? 'CampaignExport' : 'BeneficiaryExport', $filters['campaign_id'] ?? null, null,
            ['format' => $filters['format'] ?? 'csv', 'scope' => $scope, 'campaign' => $scope === 'campaign' ? $data->campaign($org, $filters['campaign_id'])->name : null]);

        return $data->send($org, $scope, $filters, $r->user());
    }
}
