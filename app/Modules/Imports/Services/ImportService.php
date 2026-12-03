<?php

namespace App\Modules\Imports\Services;

use App\Models\User;
use App\Modules\Access\Services\AccessService;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Notifications\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * CSV import with preview. Nothing is written to beneficiaries until the batch is confirmed.
 * Existing beneficiaries are never overwritten silently: differences are listed and only rows
 * ticked by the employee are updated.
 */
class ImportService
{
    public const HEADERS = ['national_id', 'full_name', 'phone', 'gender', 'date_of_birth', 'city', 'neighborhood', 'landmark'];
    public const FIELDS = ['full_name', 'phone', 'gender', 'date_of_birth'];

    public function __construct(private AccessService $access = new AccessService()) {}

    public function template(): string
    {
        return Csv::build(self::HEADERS, [['1234567890', 'اسم المستفيد', '0590000000', 'male', '1990-01-31', 'غزة', 'الرمال', 'بجوار مسجد ...']]);
    }

    private function fail(string $f, string $m): never
    {
        throw ValidationException::withMessages([$f => $m]);
    }

    /**
     * Parse the stored file into import_rows and return the batch id. type: beneficiaries | list.
     * For type list, $listName names the saved list that the confirm step will create.
     */
    public function preview(string $org, string $type, string $fileName, string $storedPath, ?User $actor): string
    {
        if (! in_array($type, ['beneficiaries', 'list'], true)) {
            $this->fail('type', 'نوع الاستيراد غير صالح.');
        }
        [$headers, $rows] = Csv::parse((string) Storage::disk('local')->get($storedPath));
        $required = $type === 'beneficiaries' ? ['national_id', 'full_name'] : ['national_id'];
        foreach ($required as $h) {
            if (! in_array($h, $headers, true)) {
                $this->fail('file', "العمود المطلوب «{$h}» غير موجود في الملف. حمّل القالب واستخدم نفس العناوين.");
            }
        }
        if ($rows === []) {
            $this->fail('file', 'الملف لا يحتوي على صفوف.');
        }
        if (count($rows) > 5000) {
            $this->fail('file', 'الحد الأقصى 5000 صف في كل ملف.');
        }

        return DB::transaction(function () use ($org, $type, $fileName, $storedPath, $actor, $rows) {
            $bid = (string) Str::uuid();
            DB::table('import_batches')->insert(['id' => $bid, 'organization_id' => $org, 'type' => $type, 'file_name' => $fileName, 'file_path' => $storedPath,
                'created_by' => $actor?->id, 'created_at' => now(), 'updated_at' => now()]);

            $seen = [];
            $counts = [];
            foreach ($rows as $line => $row) {
                [$status, $diff, $msg, $data] = $this->classify($org, $type, $row, $seen, $line);
                $counts[$status] = ($counts[$status] ?? 0) + 1;
                DB::table('import_rows')->insert(['id' => (string) Str::uuid(), 'import_batch_id' => $bid, 'line' => $line,
                    'national_id' => $data['national_id'] ?? null, 'data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'status' => $status,
                    'diff' => $diff ? json_encode($diff, JSON_UNESCAPED_UNICODE) : null, 'message' => $msg]);
            }
            DB::table('import_batches')->where('id', $bid)->update(['counts' => json_encode($counts)]);
            $this->access->audit($actor, $org, 'import.previewed', 'ImportBatch', $bid, null, ['file' => $fileName, 'counts' => $counts]);

            return $bid;
        });
    }

    /** @return array{0:string,1:?array,2:?string,3:array} */
    private function classify(string $org, string $type, array $row, array &$seen, int $line): array
    {
        $nid = BeneficiaryService::normalizeNationalId((string) ($row['national_id'] ?? ''));
        $data = ['national_id' => $nid];
        foreach (self::FIELDS as $f) {
            $data[$f] = trim((string) ($row[$f] ?? ''));
        }
        foreach (['city', 'neighborhood', 'landmark'] as $f) {
            $data[$f] = trim((string) ($row[$f] ?? ''));
        }
        $g = ['ذكر' => 'male', 'انثى' => 'female', 'أنثى' => 'female'];
        $data['gender'] = $g[$data['gender']] ?? strtolower($data['gender']);

        if ($nid === '') {
            return ['invalid', null, 'رقم الهوية فارغ.', $data];
        }
        if (isset($seen[$nid])) {
            return ['duplicate_in_file', null, "رقم الهوية مكرر في الملف (أول ظهور في السطر {$seen[$nid]}).", $data];
        }
        $seen[$nid] = $line;

        $existing = Beneficiary::withTrashed()->where('organization_id', $org)->where('national_id', $nid)->first();

        if ($type === 'list') {
            if (! $existing || $existing->trashed()) {
                return ['unmatched', null, 'لا يوجد مستفيد بهذا الرقم.', $data];
            }

            return ['matched', null, null, $data];
        }

        if ($data['full_name'] === '') {
            return ['invalid', null, 'الاسم مطلوب.', $data];
        }
        if ($data['gender'] !== '' && ! in_array($data['gender'], ['male', 'female'], true)) {
            return ['invalid', null, 'الجنس يجب أن يكون male أو female.', $data];
        }
        if ($data['date_of_birth'] !== '') {
            try {
                $d = Carbon::createFromFormat('Y-m-d', $data['date_of_birth']);
            } catch (\Throwable $e) {
                $d = null;
            }
            if (! $d || $d->format('Y-m-d') !== $data['date_of_birth'] || $d->isFuture()) {
                return ['invalid', null, 'تاريخ الميلاد يجب أن يكون بصيغة YYYY-MM-DD وغير مستقبلي.', $data];
            }
        }
        if (! $existing) {
            // Address columns are optional and used for NEW beneficiaries only (stored as their own address).
            [$area, $err] = app(\App\Modules\Geo\Services\AddressService::class)->resolveByNames($org, $data['city'], $data['neighborhood']);
            if ($err) {
                return ['invalid', null, $err, $data];
            }
            $data['area_id'] = $area?->id ?? '';

            return ['new', null, null, $data];
        }
        if ($existing->trashed()) {
            return ['invalid', null, 'يوجد مستفيد محذوف بهذا الرقم. أعده يدوياً أولاً.', $data];
        }
        $diff = [];
        foreach (self::FIELDS as $f) {
            $old = $existing->{$f};
            $old = $old instanceof \DateTimeInterface ? $old->format('Y-m-d') : (string) $old;
            if ($data[$f] !== '' && $data[$f] !== $old) {
                $diff[$f] = ['old' => $old, 'new' => $data[$f]];
            }
        }

        return $diff === [] ? ['exists_same', null, null, $data] : ['exists_diff', $diff, 'يوجد مستفيد بنفس الرقم ببيانات مختلفة.', $data];
    }

    /**
     * Apply the batch once. $updateRowIds = rows (exists_diff) the employee chose to update.
     * beneficiaries: creates new ones; list: creates a draft saved list. Returns result counts.
     */
    public function confirm(string $org, string $batchId, array $updateRowIds, ?User $actor, ?string $listName = null): array
    {
        return DB::transaction(function () use ($org, $batchId, $updateRowIds, $actor, $listName) {
            $b = DB::table('import_batches')->where('id', $batchId)->where('organization_id', $org)->lockForUpdate()->first();
            abort_unless($b, 404);
            if ($b->status !== 'preview') {
                $this->fail('batch', 'تم تنفيذ هذا الاستيراد أو إلغاؤه مسبقاً.');
            }
            $rows = DB::table('import_rows')->where('import_batch_id', $b->id)->orderBy('line')->get();
            $res = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'matched' => 0];
            $svc = new BeneficiaryService();

            if ($b->type === 'beneficiaries') {
                foreach ($rows as $r) {
                    $d = json_decode($r->data, true);
                    if ($r->status === 'new') {
                        $nb = $svc->create($org, array_filter($d, fn ($v) => $v !== ''), $actor);
                        if (($d['area_id'] ?? '') !== '' || ($d['landmark'] ?? '') !== '') {
                            app(\App\Modules\Beneficiaries\Services\HouseholdService::class)->setOverride($nb, ($d['area_id'] ?? '') !== '' ? \App\Modules\Geo\Models\Area::where('organization_id', $org)->find($d['area_id']) : null, ($d['landmark'] ?? '') !== '' ? $d['landmark'] : null);
                        }
                        DB::table('import_rows')->where('id', $r->id)->update(['result' => 'created']);
                        $res['created']++;
                    } elseif ($r->status === 'exists_diff' && in_array($r->id, $updateRowIds, true)) {
                        $ben = Beneficiary::where('organization_id', $org)->where('national_id', $r->national_id)->firstOrFail();
                        $svc->update($ben, array_map(fn ($x) => $x['new'], json_decode($r->diff, true)), $actor);
                        DB::table('import_rows')->where('id', $r->id)->update(['apply_update' => true, 'result' => 'updated']);
                        $res['updated']++;
                    } else {
                        DB::table('import_rows')->where('id', $r->id)->update(['result' => 'skipped']);
                        $res['skipped']++;
                    }
                }
            } else {
                $lists = new SavedListService($this->access);
                $listId = $lists->create($org, $listName ?: pathinfo($b->file_name, PATHINFO_FILENAME), 'استيراد ملف: ' . $b->file_name, $actor);
                $ids = [];
                foreach ($rows as $r) {
                    if ($r->status === 'matched') {
                        $ids[] = Beneficiary::where('organization_id', $org)->where('national_id', $r->national_id)->value('id');
                        $res['matched']++;
                    } else {
                        $res['skipped']++;
                    }
                }
                $lists->addVersion($org, $listId, $ids, $actor, $b->file_name, $b->file_path);
                DB::table('import_batches')->where('id', $b->id)->update(['saved_list_id' => $listId]);
                if ($res['skipped'] > 0 && $actor) {
                    app(NotificationService::class)->toUser($org, $actor->id, 'list_conflict', 'قائمة مستوردة فيها صفوف غير مطابقة (' . $res['skipped'] . ')', $b->file_name, '/admin/imports/' . $b->id);
                }
            }
            DB::table('import_batches')->where('id', $b->id)->update(['status' => 'confirmed', 'confirmed_at' => now(), 'counts' => json_encode(array_merge(json_decode($b->counts, true) ?: [], ['result' => $res])), 'updated_at' => now()]);
            $this->access->audit($actor, $org, 'import.confirmed', 'ImportBatch', $b->id, null, $res);

            return $res;
        });
    }

    public function cancel(string $org, string $batchId, ?User $actor): void
    {
        $n = DB::table('import_batches')->where('id', $batchId)->where('organization_id', $org)->where('status', 'preview')->update(['status' => 'cancelled', 'updated_at' => now()]);
        $n || $this->fail('batch', 'لا يمكن إلغاء هذا الاستيراد.');
        $this->access->audit($actor, $org, 'import.cancelled', 'ImportBatch', $batchId);
    }

    /** CSV of rows that need attention. */
    public function errorReport(string $org, string $batchId): string
    {
        $b = DB::table('import_batches')->where('id', $batchId)->where('organization_id', $org)->first();
        abort_unless($b, 404);
        $rows = DB::table('import_rows')->where('import_batch_id', $b->id)->whereIn('status', ['invalid', 'duplicate_in_file', 'unmatched', 'exists_diff'])->orderBy('line')->get();

        return Csv::build(['line', 'national_id', 'status', 'message'], $rows->map(fn ($r) => [$r->line, $r->national_id, $r->status, $r->message]));
    }
}
