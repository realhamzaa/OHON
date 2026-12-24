<?php

namespace App\Http\Controllers\Admin;

use App\Jobs\BuildExport;
use App\Modules\Access\Services\AccessService;
use App\Modules\Imports\Services\ExportData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class ExportController extends AdminController
{
    public function __construct(private ExportData $data) {}

    public function index(Request $request)
    {
        $organization = $this->organization($request);
        $exports = DB::table('export_requests')->where('organization_id', $organization)
            ->where('user_id', $request->user()->id)->when($request->routeIs('center.*'), fn ($query) => $query->where('filters->center_id', $request->attributes->get('center_membership')->center_id)
                ->whereIn('scope', ['center-beneficiaries', 'center-receipts']))
            ->orderByDesc('created_at')->orderByDesc('id')->simplePaginate(20);

        return view('admin.imports.exports', compact('exports'));
    }

    public function beneficiaries(Request $request)
    {
        return $this->queue($request, 'beneficiaries');
    }

    public function campaign(Request $request, string $campaign)
    {
        return $this->queue($request, 'campaign', $campaign);
    }

    public function report(Request $request, string $report)
    {
        abort_unless(isset(\App\Modules\Reports\Services\ReportService::REPORTS[$report]), 404);

        return $this->queue($request, 'report', extra: ['report_key' => $report]);
    }

    public function importErrors(Request $request, string $batch)
    {
        $organization = $this->allow($request, 'imports.manage');
        abort_unless(DB::table('import_batches')->where('organization_id', $organization)->where('id', $batch)->exists(), 404);

        return $this->queue($request, 'import-errors', extra: ['batch_id' => $batch]);
    }

    public function importRepaired(Request $request, string $batch)
    {
        $organization = $this->allow($request, 'imports.manage');
        $record = DB::table('import_batches')->where('organization_id', $organization)->where('id', $batch)
            ->where('type', 'beneficiaries')->whereIn('status', ['preview','confirmed'])->first();
        abort_unless($record, 404);
        $counts = json_decode((string) $record->counts, true) ?: [];

        return $this->queue($request, 'import-repaired', extra: [
            'batch_id'=>$batch, 'format'=>'xlsx', 'review_revision'=>$counts['review_revision'] ?? '',
        ]);
    }

    public function center(Request $request, string $kind)
    {
        abort_unless(in_array($kind, ['beneficiaries', 'receipts'], true), 404);

        return $this->queue($request, 'center-'.$kind, extra: ['center_id' => $request->attributes->get('center_membership')->center_id]);
    }

    private function organization(Request $request): string
    {
        return $request->attributes->get('center_membership')?->organization_id ?? $this->orgId($request);
    }

    private function queue(Request $request, string $scope, ?string $campaign = null, array $extra = [])
    {
        $organization = $this->organization($request);
        $input = $request->validate([
            'format' => 'nullable|in:csv,xlsx', 'area_id' => 'nullable|uuid',
            'center_id' => 'nullable|uuid', 'status' => 'nullable|string|max:24',
            'campaign_id' => 'nullable|uuid', 'national_id' => 'nullable|string|max:30',
            'from' => 'nullable|date_format:Y-m-d', 'to' => ['nullable','date_format:Y-m-d', \Illuminate\Validation\Rule::when($request->filled('from'), 'after_or_equal:from')],
            'action' => 'nullable|string|max:100', 'q' => 'nullable|string|max:150',
        ]);
        $input = $extra + $input + ['locale' => app()->getLocale()];
        abort_unless($this->data->allowed($request->user(), $organization, $scope, $input), 403);
        if ($campaign !== null) {
            $this->data->campaign($organization, $campaign);
            $input['campaign_id'] = $campaign;
        }
        $id = (string) Str::uuid();
        DB::transaction(function () use ($id, $organization, $request, $scope, $input) {
            DB::table('export_requests')->insert([
                'id' => $id, 'organization_id' => $organization, 'user_id' => $request->user()->id,
                'scope' => $scope, 'format' => $input['format'] ?? 'csv', 'filters' => json_encode($input, JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            app(AccessService::class)->audit($request->user(), $organization, 'export.requested', 'ExportRequest', $id, null,
                ['format' => $input['format'] ?? 'csv', 'scope' => $scope]);
        });
        try {
            BuildExport::dispatch($id)->onConnection('database')->onQueue('exports');
        } catch (Throwable $error) {
            (new BuildExport($id))->failed($error);
            report($error);
        }

        return redirect()->route($request->routeIs('center.*') ? 'center.exports.index' : 'admin.exports.index');
    }

    public function download(Request $request, string $id)
    {
        $organization = $this->organization($request);
        $export = DB::table('export_requests')->where('id', $id)->where('organization_id', $organization)
            ->where('user_id', $request->user()->id)->where('status', 'ready')->first();
        abort_unless($export && $export->finished_at >= now()->subDay()->toDateTimeString(), 404);
        abort_unless($this->data->allowed($request->user(), $organization, $export->scope, json_decode($export->filters, true, flags: JSON_THROW_ON_ERROR)), 403);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($export->path), 404);

        return $disk->download($export->path, $export->filename, [
            'Content-Type' => $export->format === 'xlsx'
                ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
                : 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
