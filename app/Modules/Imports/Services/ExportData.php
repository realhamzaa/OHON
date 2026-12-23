<?php

namespace App\Modules\Imports\Services;

use App\Models\User;
use App\Modules\Access\Services\AccessService;
use App\Modules\Beneficiaries\Services\RegistrySearch;
use App\Modules\Geo\Services\AddressService;
use App\Modules\Inventory\Services\InventoryService;
use App\Modules\Reports\Services\ReportService;
use App\Support\Home;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ExportData
{
    public function allowed(User $user, string $organization, string $scope, array $filters): bool
    {
        $permission = match ($scope) {
            'campaign' => 'campaigns.view',
            'beneficiaries' => 'beneficiaries.view',
            'report' => ReportService::REPORTS[$filters['report_key'] ?? '']['perm'] ?? null,
            'import-errors', 'import-repaired' => 'imports.manage',
            'center-beneficiaries', 'center-receipts' => 'center.manage',
            default => null,
        };
        $center = null;
        if (str_starts_with($scope, 'center-')) {
            $center = $filters['center_id'] ?? null;
            if (! $center || ! Home::centerMemberships($user)
                ->contains(fn ($membership) => $membership->organization_id === $organization && $membership->center_id === $center)) {
                return false;
            }
        }

        return $user->is_active && $permission && app(AccessService::class)->can($user, $organization, $permission, $center);
    }

    public function campaign(string $organization, string $id): object
    {
        $campaign = DB::table('campaigns')->where('id', $id)->where('organization_id', $organization)->first();
        abort_unless($campaign, 404);

        return $campaign;
    }

    public function dataset(string $organization, string $scope, array $filters, ?User $user = null): array
    {
        if ($scope === 'campaign') {
            $campaign = $this->campaign($organization, $filters['campaign_id']);

            $code = preg_replace('/[^A-Za-z0-9_-]+/', '-', $campaign->code);
            $code = trim((string) $code, '-') ?: $campaign->id;

            return ['campaign-'.$code, ['national_id', 'name', 'household_code', 'center', 'status', 'aid_type', 'entitled', 'delivered', 'remaining', 'full_name_ar', 'full_name_en', 'scheduled_on'], $this->campaignRows($campaign, $filters)];
        }

        if ($scope === 'report') {
            $key = $filters['report_key'];
            abort_unless(isset(ReportService::REPORTS[$key]) && $user, 404);
            if (in_array($key, ['stock', 'movements'], true)) {
                $filters['_warehouses'] = app(InventoryService::class)->accessibleWarehouseIds($organization, $user);
            }
            $report = app(ReportService::class)->run($key, $organization, $filters, export: true);

            return ['report-'.$key, $report['columns'], $report['rows']];
        }

        if ($scope === 'import-errors') {
            $batch = DB::table('import_batches')->where('organization_id', $organization)->where('id', $filters['batch_id'])->first();
            abort_unless($batch, 404);
            $rows = DB::table('import_rows')->where('import_batch_id', $batch->id)
                ->where(fn ($query) => $query->whereIn('status', ['invalid', 'duplicate_in_file', 'unmatched', 'exists_diff'])->orWhereNotNull('relationship_issue'))->lazyById(500, 'line')
                ->map(function ($row) {
                    $data = json_decode($row->data, true) ?: [];
                    $formulas = $data['formula_cells'] ?? [];
                    $message = $formulas
                        ? implode(' ', array_map(WorkbookFormulaIssue::describe(...), $formulas)).' '.__(WorkbookFormulaIssue::REPAIR)
                        : $row->message;

                    return [$row->source_line ?? $row->line, $row->national_id, $row->status, $message,
                        $row->original_sheet ?: $row->source_sheet, $row->serial_number, $row->relationship_issue];
                });

            return ['import-errors', ['line', 'national_id', 'status', 'message', 'sheet', 'serial_number', 'relationship_issue'], $rows];
        }

        if ($scope === 'center-beneficiaries' || $scope === 'center-receipts') {
            return app(CenterExportData::class)->dataset($organization, $scope, $filters);
        }

        $query = app(RegistrySearch::class)->query($organization, '', area: $filters['area_id'] ?? null)->toBase();

        return ['beneficiaries', ['beneficiary_number', 'national_id', 'full_name', 'phone', 'gender', 'date_of_birth', 'is_active', 'city', 'neighborhood', 'landmark', 'full_name_ar', 'full_name_en'], $this->beneficiaryRows($organization, $query)];
    }

    public function send(string $organization, string $scope, array $filters, User $user)
    {
        [$name, $header, $rows] = $this->dataset($organization, $scope, $filters, $user);

        return $this->sendPrepared($scope, $filters, $name, $header, $rows);
    }

    public function sendPrepared(string $scope, array $filters, string $name, array $header, iterable $rows)
    {
        $preview = [];
        $iterator = (function () use ($rows) {
            yield from $rows;
        })();
        while ($iterator->valid() && count($preview) < 2000) {
            $preview[] = $iterator->current();
            $iterator->next();
        }
        if ($iterator->valid()) {
            return view('admin.imports.queue-export', compact('scope', 'filters'));
        }

        $format = $filters['format'] ?? 'csv';
        if ($format === 'csv' && (str_starts_with($scope, 'center-') || in_array($scope, ['report', 'import-errors'], true))) {
            return response(Csv::build($header, $preview), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="'.$name.'.csv"',
            ]);
        }

        return $this->download($name.'.csv', $header, $preview, $format);
    }

    private function download(string $name, array $header, iterable $rows, string $format)
    {
        if ($format === 'xlsx') {
            return response()->streamDownload(
                fn () => Spreadsheet::outputXlsx($header, $rows),
                substr($name, 0, -4).'.xlsx',
                ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            );
        }

        return response()->streamDownload(function () use ($header, $rows) {
            $stream = fopen('php://output', 'wb');
            try {
                Csv::write($stream, $header, $rows);
            } finally {
                fclose($stream);
            }
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function writeFile(object $export, string $path, User $user): string
    {
        $filters = json_decode($export->filters, true, flags: JSON_THROW_ON_ERROR);
        if ($export->scope === 'import-repaired') {
            abort_unless($this->allowed($user, $export->organization_id, $export->scope, $filters), 403);
            $batch = DB::table('import_batches')->where('organization_id', $export->organization_id)
                ->where('id', $filters['batch_id'])->where('type', 'beneficiaries')
                ->whereIn('status', ['preview', 'confirmed'])->first();
            abort_unless($batch, 404);
            $counts = json_decode((string) $batch->counts, true) ?: [];
            abort_unless(($counts['review_revision'] ?? '') === $filters['review_revision'], 409);
            app(ImportService::class)->writeRepaired($batch->id, ($filters['locale'] ?? 'ar') === 'en', $path);

            return 'ohon-repaired.xlsx';
        }
        if ($export->scope === 'import-errors' && $export->format === 'xlsx') {
            abort_unless($this->allowed($user, $export->organization_id, $export->scope, $filters), 403);
            app(ImportErrorWorkbook::class)->write($export->organization_id, $filters['batch_id'], $path);

            return 'import-errors.xlsx';
        }
        [$name, $header, $rows] = $this->dataset($export->organization_id, $export->scope, $filters, $user);
        if ($export->format === 'xlsx') {
            Spreadsheet::writeXlsx($path, $header, $rows);
        } else {
            $stream = fopen($path, 'wb');
            if (! $stream) {
                throw new RuntimeException('Unable to open export file.');
            }
            try {
                Csv::write($stream, $header, $rows);
            } finally {
                fclose($stream);
            }
        }

        return $name.'.'.$export->format;
    }

    private function beneficiaryRows(string $org, Builder $query): \Generator
    {
        $addresses = app(AddressService::class);
        foreach ($query->lazyById(500, 'beneficiaries.beneficiary_number', 'beneficiary_number')->chunk(500) as $chunk) {
            $batch = $chunk->collect();
            $map = $addresses->effectiveMap($org, $batch->pluck('id')->all());
            foreach ($batch as $person) {
                $address = $map[$person->id] ?? [];
                yield [
                    $person->beneficiary_number, $person->national_id, $person->full_name, $person->phone, $person->gender,
                    $person->date_of_birth ? substr((string) $person->date_of_birth, 0, 10) : '', $person->is_active ? '1' : '0',
                    $address['city'] ?? '', $address['neighborhood'] ?? '', $address['landmark'] ?? '',
                    $person->full_name_ar, $person->full_name_en,
                ];
            }
        }
    }

    private function campaignRows(object $c, array $filters): iterable
    {
        $q = DB::table('entitlement_items')->join('entitlements', 'entitlements.id', '=', 'entitlement_items.entitlement_id')->join('aid_types', 'aid_types.id', '=', 'entitlement_items.aid_type_id')
            ->leftJoin('distribution_assignments', 'distribution_assignments.entitlement_id', '=', 'entitlements.id')->leftJoin('centers', 'centers.id', '=', 'distribution_assignments.center_id')
            ->leftJoin('beneficiaries', 'beneficiaries.id', '=', 'entitlements.beneficiary_id')->leftJoin('households', 'households.id', '=', 'entitlements.household_id')
            ->leftJoin('household_members as head', function ($join) {
                $join->on('head.household_id', '=', 'households.id')->where('head.is_head', true)->whereNull('head.left_at');
            })
            ->leftJoin('beneficiaries as hb', 'hb.id', '=', 'head.beneficiary_id')
            ->where('entitlements.campaign_id', $c->id);
        if ($center = ($filters['center_id'] ?? null)) {
            $q->where('distribution_assignments.center_id', $center);
        }
        if ($status = ($filters['status'] ?? null)) {
            $q->where('entitlements.status', $status);
        }

        return $q->select(['entitlement_items.id as item_id', 'households.code as hcode', 'centers.name as center', 'entitlements.status as st',
            'aid_types.name as aid', 'aid_types.name_en as aid_en', 'entitlement_items.entitled_quantity as e', 'entitlement_items.delivered_quantity as d', 'distribution_assignments.scheduled_on'])
            ->selectRaw('coalesce(beneficiaries.national_id, hb.national_id) as nid, coalesce(beneficiaries.full_name, hb.full_name) as name')
            ->selectRaw('coalesce(beneficiaries.full_name_ar, hb.full_name_ar) as full_name_ar, coalesce(beneficiaries.full_name_en, hb.full_name_en) as full_name_en')
            ->lazyById(500, 'entitlement_items.id', 'item_id')->map(fn ($x) => [$x->nid, $x->name, $x->hcode, $x->center, $x->st, app()->isLocale('en') ? ($x->aid_en ?: $x->aid) : $x->aid, $x->e, $x->d, number_format((float) $x->e - (float) $x->d, 2, '.', ''), $x->full_name_ar, $x->full_name_en, $x->scheduled_on]);
    }
}
