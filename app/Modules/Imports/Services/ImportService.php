<?php

namespace App\Modules\Imports\Services;

use App\Jobs\ApplyImport;
use App\Jobs\PrepareImport;
use App\Jobs\ReviewImport;
use App\Models\User;
use App\Modules\Access\Services\AccessService;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Services\BeneficiaryNames;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Beneficiaries\Services\HouseholdService;
use App\Modules\Beneficiaries\Services\IntakePolicy;
use App\Modules\Core\Models\Organization;
use App\Modules\Geo\Models\Area;
use App\Modules\Geo\Services\AddressService;
use App\Modules\Notifications\Services\NotificationService;
use App\Support\Labels;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Exception\IOException;
use OpenSpout\Reader\Exception\ReaderException;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * CSV import with preview. Nothing is written to beneficiaries until the batch is confirmed.
 * Existing beneficiaries are never overwritten silently: differences are listed and only rows
 * ticked by the employee are updated.
 */
class ImportService
{
    public const HEADERS = ['national_id', ...BeneficiaryNames::LANGUAGES, 'phone', 'gender', 'date_of_birth', 'marital_status', 'city', 'neighborhood', 'landmark'];

    public const FIELDS = ['full_name', ...BeneficiaryNames::LANGUAGES, 'phone', 'gender', 'date_of_birth'];

    private ?WorkbookLocations $workbookLocations = null;

    private array $requiredFields = [];

    public function __construct(private AccessService $access = new AccessService) {}

    public function template(): string
    {
        return Csv::build(self::HEADERS, [['000000001', 'اسم المستفيد', 'Example Beneficiary', '0590000000', 'male', '1990-01-31', 'single', 'غزة', 'الرمال', 'بجوار مسجد ...']]);
    }

    private function fail(string $f, string $m): never
    {
        throw ValidationException::withMessages([$f => $m]);
    }

    /**
     * Parse the stored file into import_rows and return the batch id. type: beneficiaries | list.
     * For type list, $listName names the saved list that the confirm step will create.
     */
    public function queuePreview(string $org, string $type, string $fileName, string $storedPath, User $actor): string
    {
        $id = (string) Str::uuid();
        DB::table('import_batches')->insert([
            'id' => $id, 'organization_id' => $org, 'type' => $type, 'file_name' => $fileName,
            'file_path' => $storedPath, 'created_by' => $actor->id, 'status' => 'queued',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        try {
            PrepareImport::dispatch($org, $id)->onQueue('imports');
        } catch (\Throwable $error) {
            $this->failPreview($org, $id, 'تعذّر إرسال الدفعة إلى طابور المعالجة.');
            report($error);
        }

        return $id;
    }

    public function processQueuedPreview(string $org, string $id): void
    {
        $batch = DB::table('import_batches')->where('id', $id)->where('organization_id', $org)->where('status', 'queued')->first();
        if (! $batch) {
            return;
        }
        $actor = User::find($batch->created_by);
        if (! $actor || ! $actor->is_active || ! $this->access->can($actor, $org, 'imports.manage')) {
            $this->failPreview($org, $id, 'لم تعد صلاحية الاستيراد متاحة.');

            return;
        }
        try {
            $this->preview($org, $batch->type, $batch->file_name, $batch->file_path, $actor, $id);
        } catch (ValidationException $error) {
            $this->failPreview($org, $id, $error->validator->errors()->first());
        }
    }

    public function failPreview(string $org, string $id, string $message): void
    {
        DB::table('import_batches')->where('id', $id)->where('organization_id', $org)->where('status', 'queued')
            ->update(['status' => 'failed', 'counts' => json_encode(['failure' => $message], JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
    }

    public function preview(string $org, string $type, string $fileName, string $storedPath, ?User $actor, ?string $queuedBatch = null): string
    {
        $this->workbookLocations = null;
        $this->requiredFields = $type === 'beneficiaries' ? $this->policyFields($org) : [];
        if (! in_array($type, ['beneficiaries', 'list'], true)) {
            $this->fail('type', 'نوع الاستيراد غير صالح.');
        }
        try {
            $rows = Spreadsheet::read(Storage::disk('local')->path($storedPath), families: $type === 'beneficiaries');
            $headers = $rows->current() ?? [];
            if (! in_array('national_id', $headers, true)) {
                $this->fail('file', 'العمود المطلوب «national_id» غير موجود في الملف. حمّل القالب واستخدم نفس العناوين.');
            }
            if ($type === 'beneficiaries' && ! array_intersect(['full_name', ...BeneficiaryNames::LANGUAGES], $headers)) {
                $this->fail('file', 'أضف عمودًا للاسم من قالب المستفيدين.');
            }
            $rows->next();
            $emptyTemplate = $type === 'beneficiaries' && strtolower(pathinfo($storedPath, PATHINFO_EXTENSION)) === 'xlsx'
                && array_diff(FamilyWorkbook::LEGACY_MAIN, $headers) === [];
            if (! $rows->valid() && ! $emptyTemplate) {
                $this->fail('file', 'الملف لا يحتوي على صفوف.');
            }

            return DB::transaction(function () use ($org, $type, $fileName, $storedPath, $actor, $rows, $queuedBatch) {
                $batches = DB::table('import_batches');
                $bid = $queuedBatch ?? (string) Str::uuid();
                if ($queuedBatch !== null) {
                    $state = (clone $batches)->where('id', $bid)->where('organization_id', $org)->lockForUpdate()->value('status');
                    if ($state !== 'queued') {
                        return $bid;
                    }
                } else {
                    $batches->insert(['id' => $bid, 'organization_id' => $org, 'type' => $type, 'file_name' => $fileName,
                        'file_path' => $storedPath, 'created_by' => $actor?->id, 'created_at' => now(), 'updated_at' => now()]);
                }

                $seen = [];
                $counts = ['policy' => $this->requiredFields, 'identity_policy' => ['digits' => $type === 'beneficiaries' ? IntakePolicy::IDENTITY_DIGITS : null]];
                $records = [];
                $total = 0;
                while ($rows->valid()) {
                    if (++$total > 100000) {
                        $this->fail('file', 'الحد الأقصى ١٠٠٬٠٠٠ صف في كل ملف.');
                    }
                    $line = $rows->key();
                    $input = $rows->current();
                    [$status, $diff, $msg, $data] = $this->classify($org, $type, $input, $seen, $line);
                    $this->summarize($counts, $status, $data);
                    $records[] = ['id' => (string) Str::uuid(), 'import_batch_id' => $bid, 'line' => $line,
                        'national_id' => $data['national_id'] ?? null, 'data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'status' => $status,
                        'diff' => $diff ? json_encode($diff, JSON_UNESCAPED_UNICODE) : null, 'message' => $msg,
                        'source_sheet' => $input['_sheet'] ?? null, 'source_line' => $input['_line'] ?? null,
                        'original_sheet' => $input['_sheet_name'] ?? null,
                        'serial_number' => isset($input['_sheet']) ? mb_substr((string) ($input['serial_number'] ?? ''), 0, 80) : null];
                    if (count($records) === 100) {
                        DB::table('import_rows')->insert($records);
                        $records = [];
                    }
                    $rows->next();
                }
                if ($records !== []) {
                    DB::table('import_rows')->insert($records);
                }
                $warnings = FamilyWorkbook::previewRelations($org, $bid);
                if ($warnings) {
                    $counts['relationships'] = $warnings;
                }
                $batches->where('id', $bid)->update(['status' => 'preview', 'counts' => json_encode($counts), 'updated_at' => now()]);
                $this->access->audit($actor, $org, 'import.previewed', 'ImportBatch', $bid, null, ['file' => $fileName, 'counts' => $counts]);

                return $bid;
            });
        } catch (IOException|ReaderException $error) {
            $this->fail('file', 'تعذّرت قراءة ملف Excel. تأكد من صلاحيته ومن أنه غير مشفّر.');
        }
    }

    /** @return array{0:string,1:?array,2:?string,3:array} */
    private function classify(string $org, string $type, array $row, array &$seen, int $line, array $review = []): array
    {
        $data = [];
        if ($type === 'beneficiaries') {
            $data['source'] = array_intersect_key($row, array_flip([...WorkbookRepair::EDITABLE,
                '_sheet', '_sheet_name', '_line', '_cell_types', '_date_1904', '_formula_cells']));
            $data['review'] = $review;
            if (empty($row['_formula_cells'])) {
                [$row, $data['repairs'], $data['issues']] = WorkbookRepair::normalize($row, $review['date_order'] ?? null);
            }
        }
        $nid = BeneficiaryService::normalizeNationalId((string) ($row['national_id'] ?? ''));
        $data['national_id'] = mb_substr($nid, 0, 30);
        foreach (self::FIELDS as $f) {
            $data[$f] = trim((string) ($row[$f] ?? ''));
        }
        foreach (['city', 'neighborhood', 'landmark'] as $f) {
            $data[$f] = trim((string) ($row[$f] ?? ''));
        }
        if (! empty($review['skipped'])) {
            return ['ignored', null, null, $data];
        }
        if (is_array($row['_formula_cells'] ?? null) && $row['_formula_cells'] !== []) {
            $data['formula_cells'] = $row['_formula_cells'];

            return ['invalid', null, WorkbookFormulaIssue::describe($data['formula_cells'][0]).' '.__(WorkbookFormulaIssue::REPAIR), $data];
        }
        $existing = null;
        if ($type === 'beneficiaries' && $nid !== '' && mb_strlen($nid) <= 30 && ! isset($data['issues']['national_id'])) {
            $existing = Beneficiary::withTrashed()->where('organization_id', $org)->where('national_id', $nid)->first();
            if ($existing) {
                $data['identity_status'] = $existing->trashed() ? 'archived' : 'existing';
            }
        }
        if ($type === 'beneficiaries' && $data['phone'] !== '' && ! preg_match(IntakePolicy::PHONE_REGEX, $data['phone'])) {
            $data['issues']['phone'] = ['original' => $data['phone'], 'reason' => IntakePolicy::PHONE_MESSAGE];
        }
        if (! empty($data['issues'])) {
            return ['needs_repair', null, reset($data['issues'])['reason'], $data];
        }
        if ($type === 'beneficiaries') {
            $required = ($row['_sheet'] ?? null) === 'children'
                ? array_intersect($this->requiredFields, ['date_of_birth']) : $this->requiredFields;
            foreach ($required as $field) {
                if (blank($row[$field] ?? null)) {
                    $label = FamilyWorkbook::LABELS[$field][1] ?? $field;
                    $data['issues'][$field] = ['original' => '', 'reason' => 'الحقل إلزامي حسب متطلبات البيانات.'];

                    return ['needs_repair', null, __('الحقل :field إلزامي حسب متطلبات البيانات.', ['field' => __($label)]), $data];
                }
            }
        }
        if (isset($row['_sheet'])) {
            [$status, $issue, $extra] = $this->validateWorkbookRow($org, $row, $data);
            $data += $extra;
            if ($status) {
                return ['invalid', null, $issue, $data];
            }
        }
        if ($type === 'beneficiaries' && ! isset($row['_sheet']) && filled($row['marital_status'] ?? null)) {
            $data['marital_status'] = FamilyWorkbook::marital($row['marital_status']);
            if (! array_key_exists($data['marital_status'], Labels::MARITAL)) {
                return ['invalid', null, 'الحالة الاجتماعية غير معروفة.', $data];
            }
        }
        $g = ['ذكر' => 'male', 'انثى' => 'female', 'أنثى' => 'female'];
        $data['gender'] = $g[$data['gender']] ?? strtolower($data['gender']);

        if ($nid === '') {
            return ['invalid', null, 'رقم الهوية فارغ.', $data];
        }
        if (mb_strlen($nid) > 30) {
            $data['national_id'] = mb_substr($nid, 0, 30);

            return ['invalid', null, 'رقم الهوية أطول من ٣٠ حرفًا.', $data];
        }
        foreach (['full_name' => 200, 'full_name_ar' => 200, 'full_name_en' => 200, 'phone' => 30, 'city' => 150, 'neighborhood' => 150, 'landmark' => 500] as $field => $length) {
            if (mb_strlen($data[$field]) > $length) {
                return ['invalid', null, "قيمة الحقل {$field} أطول من الحد المسموح.", $data];
            }
        }
        if (isset($seen[$nid])) {
            return ['duplicate_in_file', null, "رقم الهوية مكرر في الملف (أول ظهور في السطر {$seen[$nid]}).", $data];
        }
        $seen[$nid] = $line;

        if ($type === 'list') {
            $existing = Beneficiary::withTrashed()->where('organization_id', $org)->where('national_id', $nid)->first();
            if (! $existing || $existing->trashed()) {
                return ['unmatched', null, 'لا يوجد مستفيد بهذا الرقم.', $data];
            }

            return ['matched', null, null, $data];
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
        if (isset($row['_sheet'])) {
            $names = array_filter(array_intersect_key($data, array_flip(['full_name', ...BeneficiaryNames::LANGUAGES])), fn ($value) => $value !== '');
            if (! $names) {
                $data['issues']['full_name'] = ['original' => '', 'reason' => 'أدخل الاسم بالعربية أو الإنجليزية.'];

                return ['needs_repair', null, 'أدخل الاسم بالعربية أو الإنجليزية.', $data];
            }
            foreach ($names as $field => $name) {
                if (empty($review['short_name']) && preg_match_all('/[\p{L}]+/u', $name) < (preg_match('/\p{Arabic}/u', $name) ? 3 : 2)) {
                    $data['issues'][$field] = ['original' => $name, 'reason' => 'راجع الاسم؛ قد يكون ناقصًا.'];

                    return ['needs_repair', null, 'راجع الاسم؛ قد يكون ناقصًا.', $data];
                }
            }
        }
        if (! $existing) {
            if (app(BeneficiaryService::class)->hasActiveResident($org, $nid)) {
                return ['invalid', null, BeneficiaryService::HOUSEHOLD_MEMBER_MESSAGE, $data];
            }
            if ($data['full_name'] === '' && $data['full_name_ar'] === '' && $data['full_name_en'] === '') {
                return ['invalid', null, 'أدخل الاسم بالعربية أو الإنجليزية.', $data];
            }
            if (! isset($row['_sheet'])) {
                [$area, $err] = app(AddressService::class)->resolveByNames($org, $data['city'], $data['neighborhood']);
                if ($err) {
                    return ['invalid', null, $err, $data];
                }
                $data['area_id'] = $area?->id ?? '';
            }

            $data['matches'] = app(IdentityMatch::class)->candidates($org, $data);
            $strong = $this->strongMatches($data);
            if ($strong && ($review['match_signature'] ?? null) !== $this->matchSignature($strong)) {
                return ['review_match', null, 'افتح المطابقة المحتملة وراجع السجلين قبل التأكيد.', $data];
            }

            return ['new', null, null, $data];
        }
        if ($existing->trashed()) {
            return ['invalid', null, 'يوجد مستفيد محذوف بهذا الرقم. أعده يدوياً أولاً.', $data];
        }
        $diff = [];
        foreach ([...self::FIELDS, 'marital_status'] as $f) {
            if (! isset($data[$f])) {
                continue;
            }
            if ($f === 'full_name' && ($data['full_name_ar'] !== '' || $data['full_name_en'] !== '')) {
                continue;
            }
            $old = $existing->{$f};
            $old = $old instanceof \DateTimeInterface ? $old->format('Y-m-d') : (string) $old;
            if ($data[$f] !== '' && $data[$f] !== $old) {
                $diff[$f] = ['old' => $old, 'new' => $data[$f]];
            }
        }

        if (isset($row['_sheet'])) {
            if ($data['area_id'] !== '' && $data['area_id'] !== $existing->override_area_id) {
                $diff['area_id'] = ['old' => $existing->overrideArea?->displayName(), 'new' => $data['area_name']];
            }
            if ($data['landmark'] !== '' && $data['landmark'] !== $existing->override_address_line) {
                $diff['landmark'] = ['old' => $existing->override_address_line, 'new' => $data['landmark']];
            }
        }

        $data['baseline'] = $this->fingerprint($existing);
        if ($diff === [] && ! empty($data['kinships'])) {
            return ['exists_diff', [], 'تتطلب إضافة القرابة إلى سجل موجود اختيار الصف.', $data];
        }

        return $diff === [] ? ['exists_same', null, null, $data] : ['exists_diff', $diff, 'يوجد مستفيد بنفس الرقم ببيانات مختلفة.', $data];
    }

    private function validateWorkbookRow(string $org, array $row, array $data): array
    {
        $status = FamilyWorkbook::marital($row['marital_status'] ?? '');
        if ($status !== '' && ! array_key_exists($status, Labels::MARITAL)) {
            return [true, 'الحالة الاجتماعية غير معروفة.', []];
        }
        $kinships = [];
        foreach (FamilyWorkbook::RELATIONS as $field => $kind) {
            $identity = BeneficiaryService::normalizeNationalId($row[$field] ?? '');
            if ($identity === '') {
                continue;
            }
            if ($identity === $data['national_id'] || mb_strlen($identity) > 30 || in_array($identity, $kinships, true)
                || ($kind === 'spouse' && $status !== 'married')) {
                return [true, 'راجع هوية القريب والحالة الاجتماعية؛ توجد علاقة ذاتية أو غير صالحة.', []];
            }
            $kinships[$kind] = $identity;
        }
        [$area, $geoError] = empty($row['city']) && empty($row['neighborhood']) && empty($row['area'])
            ? [null, null]
            : ($this->workbookLocations ??= new WorkbookLocations($org))->resolve($row);
        if ($geoError) {
            return [true, $geoError, ['geography_review' => true]];
        }

        return [false, null, ['marital_status' => $status, 'kinships' => $kinships, 'area_id' => $area?->id ?? '', 'area_name' => $area?->displayName()]];
    }

    public function review(string $org, string $batchId, array $action, User $actor, ?string $token = null): void
    {
        DB::transaction(function () use ($org, $batchId, $action, $actor, $token) {
            $batches = DB::table('import_batches')->where('id', $batchId)->where('organization_id', $org);
            $batch = $batches->lockForUpdate()->first();
            abort_unless($batch && $batch->type === 'beneficiaries', 404);
            if ($batch->status !== ($token !== null ? 'rechecking' : 'preview') || ($token !== null && $batch->confirm_token !== $token)) {
                if ($token !== null) {
                    return;
                }
                $this->fail('batch', __('الدفعة غير متاحة للمراجعة الآن.'));
            }
            $this->workbookLocations = null;
            $this->requiredFields = $this->policyFields($org);
            $seen = [];
            $counts = ['policy' => $this->requiredFields, 'identity_policy' => ['digits' => IntakePolicy::IDENTITY_DIGITS],
                'review_revision' => (string) Str::uuid()];
            $rows = DB::table('import_rows')->where('import_batch_id', $batchId);
            if (isset($action['row']) && ! (clone $rows)->where('id', $action['row'])->exists()) {
                abort(404);
            }
            foreach ($rows->lazyById(250, 'line') as $row) {
                $old = json_decode((string) $row->data, true) ?: [];
                if (! isset($old['source'])) {
                    $this->fail('batch', __('أعد رفع الملف لإتاحة تعديل الخلايا لهذه الدفعة القديمة.'));
                }
                $source = $old['source'];
                $review = $old['review'] ?? [];
                if (($action['row'] ?? null) === $row->id) {
                    $review = $this->applyReviewAction($review, $old, $action);
                } elseif ($action['action'] === 'date_order') {
                    $review['date_order'] = $action['date_order'];
                }
                $input = array_replace($source, $review['edits'] ?? []);
                foreach (array_keys($review['edits'] ?? []) as $field) {
                    unset($input['_cell_types'][$field]);
                    $input['_formula_cells'] = array_values(array_filter($input['_formula_cells'] ?? [],
                        static fn ($issue) => ($issue['field'] ?? null) !== $field));
                }
                [$status, $diff, $message, $data] = $this->classify($org, 'beneficiaries', $input, $seen, $row->line, $review);
                $data['source'] = $source;
                $this->summarize($counts, $status, $data);
                (clone $rows)->where('id', $row->id)->update([
                    'data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'status' => $status,
                    'national_id' => $data['national_id'] ?? null, 'message' => $message,
                    'diff' => $diff === null ? null : json_encode($diff, JSON_UNESCAPED_UNICODE),
                    'mother_resolution' => null, 'relationship_issue' => null,
                ]);
            }
            $counts['relationships'] = FamilyWorkbook::previewRelations($org, $batchId);
            $batches->update(['status' => 'preview', 'confirm_token' => null, 'counts' => json_encode($counts), 'updated_at' => now()]);
            $this->access->audit($actor, $org, 'import.reviewed', 'ImportBatch', $batchId, null,
                array_intersect_key($action, array_flip(['action', 'row', 'field', 'reason', 'date_order'])));
        }, 3);
    }

    private function applyReviewAction(array $review, array $data, array $action): array
    {
        switch ($action['action']) {
            case 'edit':
                $review['edits'][$action['field']] = $action['value'] ?? '';
                unset($review['match_signature'], $review['short_name']);
                break;
            case 'choose_date':
                if (! in_array($action['value'], $data['issues']['date_of_birth']['options'] ?? [], true)) {
                    $this->fail('value', __('اختر إحدى القيم المقترحة أو عدّل الخلية يدويًا.'));
                }
                $review['edits']['date_of_birth'] = $action['value'];
                unset($review['match_signature']);
                break;
            case 'skip':
                $review['skipped'] = true;
                break;
            case 'restore':
                unset($review['skipped']);
                break;
            case 'short_name':
                if (empty($data['issues']['full_name']['original'])) {
                    $this->fail('row', __('أدخل الاسم بالعربية أو الإنجليزية.'));
                }
                $review['short_name'] = true;
                break;
            case 'distinct':
                $matches = $this->strongMatches($data);
                if (! $matches) {
                    $this->fail('row', __('لا توجد مطابقة تحتاج قرارًا في هذا الصف.'));
                }
                $review['match_signature'] = $this->matchSignature($matches);
                break;
        }

        return $review;
    }

    public function queueReview(string $org, string $batchId, array $action, User $actor): void
    {
        $token = (string) Str::uuid();
        $changed = DB::table('import_batches')->where('id', $batchId)->where('organization_id', $org)
            ->where('type', 'beneficiaries')->where('status', 'preview')->update(['status' => 'rechecking', 'confirm_token' => $token, 'updated_at' => now()]);
        if (! $changed) {
            $this->fail('batch', __('الدفعة غير متاحة للمراجعة الآن.'));
        }
        try {
            ReviewImport::dispatch($org, $batchId, $token, $action, $actor->id)->onQueue('imports');
        } catch (\Throwable $exception) {
            $this->failReview($org, $batchId, $token, __('تعذّرت إعادة فحص الدفعة.'));
            throw $exception;
        }
    }

    public function failReview(string $org, string $batchId, string $token, string $message): void
    {
        DB::transaction(function () use ($org, $batchId, $token, $message) {
            $query = DB::table('import_batches')->where('organization_id', $org)->where('id', $batchId)->where('status', 'rechecking')->where('confirm_token', $token);
            if ($row = $query->lockForUpdate()->first()) {
                $counts = json_decode((string) $row->counts, true) ?: [];
                $counts['confirmation_error'] = $message;
                $query->update(['status' => 'preview', 'confirm_token' => null, 'counts' => json_encode($counts, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
            }
        });
    }

    public function exportRepaired(string $batch, bool $english): void
    {
        $file = tempnam(sys_get_temp_dir(), 'ohon-repaired-');
        if ($file === false) {
            throw new \RuntimeException('Unable to create the workbook.');
        }
        try {
            $this->writeRepaired($batch, $english, $file);
            readfile($file);
        } finally {
            unlink($file);
        }
    }

    public function writeRepaired(string $batch, bool $english, string $file): void
    {
        $base = DB::table('import_rows')->where('import_batch_id', $batch);
        $family = (clone $base)->whereNotNull('source_sheet')->exists();
        $sheets = $family ? [
            'beneficiaries' => FamilyWorkbook::MAIN, 'children' => FamilyWorkbook::CHILDREN,
        ] : ['beneficiaries' => array_values(array_unique([...self::HEADERS, 'full_name']))];
        $writer = new Writer;
        $writer->openToFile($file);
        try {
            foreach ($sheets as $key => $fields) {
                $sheet = $key === 'children' ? $writer->addNewSheetAndMakeItCurrent() : $writer->getCurrentSheet();
                $sheet->setName($key === 'children' ? ($english ? 'Children' : 'أبناء') : ($english ? 'Beneficiaries' : 'المستفيدون'));
                $sheet->setSheetView((new SheetView)->setRightToLeft(! $english)->setFreezeRow(2));
                $writer->addRow(Row::fromValues($fields, WorkbookTemplate::headingStyle()));
                $valid = (clone $base)->whereIn('status', ['new', 'exists_diff', 'exists_same']);
                if ($family) {
                    $valid->where('source_sheet', $key);
                }
                foreach ($valid->lazyById(500, 'line') as $row) {
                    $data = json_decode((string) $row->data, true);
                    $input = array_replace($data['source'] ?? [], $data['review']['edits'] ?? []);
                    foreach ($data['repairs'] ?? [] as $field => $repair) {
                        $input[$field] = $repair['proposed'];
                    }
                    foreach (FamilyWorkbook::RELATIONS as $field => $kind) {
                        if (isset($data['kinships'][$kind])) {
                            $input[$field] = $data['kinships'][$kind];
                        }
                    }
                    $input = array_replace($input, array_intersect_key($data, array_flip(['national_id', ...self::FIELDS, 'marital_status'])));
                    $input['serial_number'] = $row->serial_number ?? '';
                    $writer->addRow(new Row(array_map(
                        static fn ($field) => new StringCell((string) ($input[$field] ?? ''), null), $fields
                    )));
                }
            }
        } finally {
            $writer->close();
        }
    }

    private function assertRevision(object $batch, ?string $revision): void
    {
        $current = json_decode((string) $batch->counts, true)['review_revision'] ?? '';
        if ($revision !== null && $revision !== $current) {
            $this->fail('batch', __('تغيّرت المعاينة. افتحها مجددًا قبل التأكيد.'));
        }
    }

    private function policyFields(string $org): array
    {
        $policy = app(IntakePolicy::class);

        return array_values($policy->workbookFields($policy->required($org)));
    }

    private function summarize(array &$counts, string $status, array $data): void
    {
        $counts[$status] = ($counts[$status] ?? 0) + 1;
        foreach (['geography' => ! empty($data['geography_review']), 'repaired' => ! empty($data['repairs']),
            'existing' => ($data['identity_status'] ?? null) === 'existing', 'possible' => ! empty($data['matches']), 'high' => in_array('high', array_column($data['matches'] ?? [], 'level'), true)] as $key => $applies) {
            if ($applies) {
                $counts['review'][$key] = ($counts['review'][$key] ?? 0) + 1;
            }
        }
    }

    private function strongMatches(array $data): array
    {
        return array_values(array_filter($data['matches'] ?? [], static fn ($match) => $match['level'] !== 'name_only'));
    }

    private function matchSignature(array $matches): string
    {
        return hash('sha256', json_encode($matches, JSON_THROW_ON_ERROR));
    }

    private function fingerprint(Beneficiary $person): string
    {
        $family = DB::table('beneficiary_kinships')->where('organization_id', $person->organization_id)
            ->where('beneficiary_id', $person->id)->orderBy('kind')->pluck('relative_id', 'kind')->all();

        return hash('sha256', json_encode([$person->id, $person->only([...self::FIELDS, 'marital_status',
            'override_area_id', 'override_address_line', 'is_active']), $family], JSON_THROW_ON_ERROR));
    }

    public function queueConfirmation(string $org, string $batch, array $update, User $actor, ?string $listName, ?string $revision = null): bool
    {
        $token = (string) Str::uuid();
        $changed = DB::transaction(function () use ($org, $batch, $token, $revision) {
            $query = DB::table('import_batches')->where('id', $batch)->where('organization_id', $org)->where('status', 'preview');
            $record = $query->lockForUpdate()->first();
            if (! $record) {
                return 0;
            }
            $this->assertRevision($record, $revision);

            return $query->update(['status' => 'confirming', 'confirm_token' => $token, 'updated_at' => now()]);
        });
        if (! $changed) {
            return false;
        }
        try {
            ApplyImport::dispatch($org, $batch, $token, $actor->id, $update, $listName)->onQueue('imports');
        } catch (\Throwable $error) {
            $this->failConfirmation($org, $batch, $token, 'تعذّر إرسال طلب التنفيذ إلى الطابور.');
            report($error);
        }

        return true;
    }

    public function processQueuedConfirmation(string $org, string $batch, string $token, int $userId, array $update, ?string $listName): void
    {
        $actor = User::find($userId);
        if (! $actor || ! $actor->is_active || ! $this->access->can($actor, $org, 'imports.manage')
            || ($update !== [] && (! $this->access->can($actor, $org, 'beneficiaries.manage') || ! $this->access->can($actor, $org, 'beneficiaries.view')))) {
            $this->failConfirmation($org, $batch, $token, 'لم تعد صلاحية تنفيذ الاستيراد متاحة.');

            return;
        }
        try {
            $this->confirm($org, $batch, $update, $actor, $listName, $token);
        } catch (ValidationException $error) {
            $this->failConfirmation($org, $batch, $token, $error->validator->errors()->first());
        }
    }

    public function failConfirmation(string $org, string $batch, string $token, string $reason): void
    {
        DB::transaction(function () use ($org, $batch, $token, $reason) {
            $query = DB::table('import_batches')->where('id', $batch)->where('organization_id', $org)
                ->where('status', 'confirming')->where('confirm_token', $token);
            $record = (clone $query)->lockForUpdate()->first();
            if ($record) {
                $counts = (json_decode((string) $record->counts, true) ?: []);
                $counts['confirmation_error'] = $reason;
                $query->update(['status' => 'preview', 'confirm_token' => null, 'counts' => json_encode($counts), 'updated_at' => now()]);
            }
        });
    }

    /**
     * Apply the batch once. $updateRowIds = rows (exists_diff) the employee chose to update.
     * beneficiaries: creates new ones; list: creates a draft saved list. Returns result counts.
     */
    public function confirm(string $org, string $batchId, array $updateRowIds, ?User $actor, ?string $listName = null, ?string $token = null, ?string $revision = null): array
    {
        return DB::transaction(function () use ($org, $batchId, $updateRowIds, $actor, $listName, $token, $revision) {
            $b = DB::table('import_batches')->where('id', $batchId)->where('organization_id', $org)->lockForUpdate()->first();
            abort_unless($b, 404);
            if ($token !== null && ($b->status !== 'confirming' || $b->confirm_token !== $token)) {
                return [];
            }
            if ($token === null && $b->status !== 'preview') {
                $this->fail('batch', 'تم تنفيذ هذا الاستيراد أو إلغاؤه مسبقاً.');
            }
            $this->assertRevision($b, $revision);
            $rows = DB::table('import_rows')->where('import_batch_id', $b->id)->lazyById(500, 'line');
            $res = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'matched' => 0];
            $svc = new BeneficiaryService;
            $updates = array_fill_keys($updateRowIds, true);

            if ($b->type === 'beneficiaries') {
                Organization::whereKey($org)->lockForUpdate()->firstOrFail();
                $policy = $this->policyFields($org);
                $previewPolicy = json_decode((string) $b->counts, true);
                if ($policy !== ($previewPolicy['policy'] ?? [])
                    || IntakePolicy::IDENTITY_DIGITS !== ($previewPolicy['identity_policy']['digits'] ?? null)) {
                    $this->fail('batch', __('تغيّرت متطلبات البيانات. أعد الفحص قبل التأكيد.'));
                }
                foreach ($rows as $r) {
                    $d = json_decode($r->data, true);
                    $diff = $r->status === 'exists_diff' && isset($updates[$r->id])
                        ? (json_decode((string) $r->diff, true) ?: []) : [];
                    if ($r->status === 'new' || ($r->status === 'exists_diff' && isset($updates[$r->id]))) {
                        foreach ([$r->national_id, ...array_values($d['kinships'] ?? [])] as $identity) {
                            if (! preg_match(IntakePolicy::IDENTITY_REGEX, (string) $identity)) {
                                $this->fail('batch', __(IntakePolicy::IDENTITY_MESSAGE).' '.__('أعد الفحص قبل التأكيد.'));
                            }
                        }
                    }
                    $phone = $r->status === 'new' ? ($d['phone'] ?? '') : ($diff['phone']['new'] ?? '');
                    if ($phone !== '' && ! preg_match(IntakePolicy::PHONE_REGEX, $phone)) {
                        $this->fail('batch', __(IntakePolicy::PHONE_MESSAGE).' '.__('أعد الفحص قبل التأكيد.'));
                    }
                    if ($r->status === 'new') {
                        if (Beneficiary::withTrashed()->where('organization_id', $org)->where('national_id', $r->national_id)->exists()) {
                            DB::table('import_rows')->where('id', $r->id)->update([
                                'result' => 'skipped', 'status' => 'exists_diff',
                                'message' => 'أضيف سجل بنفس رقم الهوية بعد المعاينة. أعد المعاينة قبل تحديثه.',
                            ]);
                            $res['skipped']++;

                            continue;
                        }
                        if ($svc->hasActiveResident($org, $r->national_id)) {
                            DB::table('import_rows')->where('id', $r->id)->update([
                                'result' => 'skipped', 'status' => 'invalid', 'message' => BeneficiaryService::HOUSEHOLD_MEMBER_MESSAGE,
                            ]);
                            $res['skipped']++;

                            continue;
                        }
                        if (isset($d['source'])) {
                            $d['matches'] = app(IdentityMatch::class)->candidates($org, $d, $batchId);
                            $strong = $this->strongMatches($d);
                            if ($strong && ($d['review']['match_signature'] ?? null) !== $this->matchSignature($strong)) {
                                DB::table('import_rows')->where('id', $r->id)->update([
                                    'result' => 'skipped', 'status' => 'review_match', 'data' => json_encode($d, JSON_UNESCAPED_UNICODE),
                                    'message' => 'ظهرت مطابقة محتملة بعد المعاينة؛ لم يُنشأ السجل.',
                                ]);
                                $res['skipped']++;

                                continue;
                            }
                        }
                        $values = array_intersect_key($d, array_flip(['national_id', ...self::FIELDS, 'marital_status']));
                        $nb = $svc->createInTransaction($org, array_filter($values, fn ($v) => $v !== ''), $actor);
                        if (($d['area_id'] ?? '') !== '' || ($d['landmark'] ?? '') !== '') {
                            app(HouseholdService::class)->setOverride($nb, ($d['area_id'] ?? '') !== '' ? Area::where('organization_id', $org)->find($d['area_id']) : null, ($d['landmark'] ?? '') !== '' ? $d['landmark'] : null);
                        }
                        DB::table('import_rows')->where('id', $r->id)->update(['result' => 'created']);
                        $res['created']++;
                    } elseif ($r->status === 'exists_diff' && isset($updates[$r->id])) {
                        $ben = Beneficiary::where('organization_id', $org)->where('national_id', $r->national_id)->lockForUpdate()->first();
                        if (! $ben || (isset($d['baseline']) && $d['baseline'] !== $this->fingerprint($ben))) {
                            DB::table('import_rows')->where('id', $r->id)->update([
                                'result' => 'skipped', 'message' => 'تغيّر سجل المستفيد منذ المعاينة؛ لم يُحدّث.',
                            ]);
                            $res['skipped']++;

                            continue;
                        }
                        $columns = array_intersect_key($diff, array_flip([...self::FIELDS, 'marital_status']));
                        if ($columns) {
                            $svc->update($ben, array_map(fn ($x) => $x['new'], $columns), $actor);
                        }
                        if (isset($diff['area_id']) || isset($diff['landmark'])) {
                            $area = isset($diff['area_id'])
                                ? Area::where('organization_id', $org)->findOrFail($d['area_id'])
                                : $ben->overrideArea;
                            app(HouseholdService::class)->setOverride($ben, $area, $diff['landmark']['new'] ?? $ben->override_address_line);
                        }
                        DB::table('import_rows')->where('id', $r->id)->update(['apply_update' => true, 'result' => 'updated']);
                        $res['updated']++;
                    } else {
                        DB::table('import_rows')->where('id', $r->id)->update(['result' => 'skipped']);
                        $res['skipped']++;
                    }
                }
            } else {
                $lists = new SavedListService($this->access);
                $listId = $lists->create($org, $listName ?: pathinfo($b->file_name, PATHINFO_FILENAME), 'استيراد ملف: '.$b->file_name, $actor);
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
                    app(NotificationService::class)->toUser($org, $actor->id, 'list_conflict', 'قائمة مستوردة فيها صفوف غير مطابقة ('.$res['skipped'].')', $b->file_name, '/admin/imports/'.$b->id);
                }
            }
            $counts = json_decode((string) $b->counts, true) ?: [];
            if ($b->type === 'beneficiaries') {
                $kinship = FamilyWorkbook::applyRelations($org, $batchId, $actor);
                if ($kinship['linked'] || $kinship['unresolved']) {
                    $res['relationships'] = $kinship;
                }
            }
            unset($counts['confirmation_error']);
            DB::table('import_batches')->where('id', $b->id)->update([
                'status' => 'confirmed', 'confirm_token' => null, 'confirmed_at' => now(),
                'counts' => json_encode($counts + ['result' => $res]), 'updated_at' => now(),
            ]);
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
        $rows = DB::table('import_rows')->where('import_batch_id', $b->id)->whereIn('status', ['invalid', 'duplicate_in_file', 'unmatched', 'exists_diff', 'needs_repair', 'review_match'])->orderBy('line')->get();

        return Csv::build(['line', 'national_id', 'status', 'message'], $rows->map(fn ($r) => [$r->source_line ?? $r->line, $r->national_id, $r->status, $r->message]));
    }
}
