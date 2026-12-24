<?php

namespace App\Modules\Imports\Services;

use App\Models\User;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Services\IntakePolicy;
use App\Modules\Beneficiaries\Services\KinshipService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FamilyWorkbook
{
    public const LEGACY_MAIN = ['serial_number', 'national_id', 'full_name', 'marital_status', 'phone', 'city', 'neighborhood', 'area', 'landmark', 'date_of_birth', 'wife_national_id', 'father_national_id'];

    public const LEGACY_CHILDREN = ['serial_number', 'national_id', 'full_name', 'date_of_birth', 'father_national_id', 'mother_national_id'];

    // Append localized names so existing column letters and older workbooks remain valid.
    public const MAIN = [...self::LEGACY_MAIN, 'full_name_ar', 'full_name_en'];

    public const CHILDREN = [...self::LEGACY_CHILDREN, 'full_name_ar', 'full_name_en'];

    public const LABELS = [
        'full_name_ar' => ['Full Name in Arabic', 'الاسم بالعربية'],
        'full_name_en' => ['Full Name in English', 'الاسم بالإنجليزية'],
        'serial_number' => ['Serial Number', 'الرقم التسلسلي'],
        'national_id' => ['National ID', 'رقم الهوية'],
        'full_name' => ['Full Name (Four Parts)', 'الاسم الرباعي'],
        'marital_status' => ['Marital Status', 'الحالة الاجتماعية'],
        'phone' => ['Mobile Number', 'رقم الجوال'],
        'city' => ['City', 'المدينة'],
        'neighborhood' => ['Neighborhood', 'الحي'],
        'area' => ['Area', 'المنطقة'],
        'landmark' => ['Detailed Address', 'العنوان التفصيلي'],
        'date_of_birth' => ['Date of Birth', 'تاريخ الميلاد'],
        'wife_national_id' => ["Wife's National ID", 'رقم هوية الزوجة'],
        'father_national_id' => ["Father's National ID", 'رقم هوية الأب'],
        'mother_national_id' => ["Mother's National ID", 'رقم هوية الأم'],
    ];

    public const RELATIONS = ['wife_national_id' => 'spouse', 'father_national_id' => 'father', 'mother_national_id' => 'mother'];

    public static function header(string $label): string
    {
        $input = mb_strtolower(trim($label));
        foreach (self::LABELS as $key => [$english, $arabic]) {
            if ($input === mb_strtolower($english) || $input === $arabic) {
                return $key;
            }
        }

        return $input;
    }

    public static function writeTemplate(string $path, bool $english, ?string $organization = null): void
    {
        $locations = $organization ? (new WorkbookLocations($organization))->branches($english) : [];
        $policy = app(IntakePolicy::class);
        $required = $organization ? $policy->workbookFields($policy->required($organization)) : [];
        (new WorkbookTemplate)->write($path, $english, $locations, $required);
    }

    public static function marital(string $value): string
    {
        $status = mb_strtolower(trim($value));

        return match ($status) {
            'أعزب', 'عزباء', 'اعزب' => 'single',
            'متزوج', 'متزوجة' => 'married',
            'مطلق', 'مطلقة' => 'divorced',
            'أرمل', 'أرملة', 'ارمل' => 'widowed',
            default => $status,
        };
    }

    public static function previewRelations(string $org, string $batch): array
    {
        $counts = [];
        $spouseClaims = self::spouseClaims($batch, false);
        $query = DB::table('import_rows')->where('import_batch_id', $batch);
        foreach ((clone $query)->whereNotNull('source_sheet')->whereIn('status', ['new', 'exists_diff', 'exists_same'])->lazyById(500, 'line') as $row) {
            $data = json_decode($row->data, true);
            $warnings = [];
            foreach ($data['kinships'] ?? [] as $kind => $identity) {
                $relative = Beneficiary::where('organization_id', $org)->where('national_id', $identity)->first(['id']);
                $staged = $relative || (clone $query)->where('national_id', $identity)->whereIn('status', ['new', 'exists_same', 'exists_diff'])->exists();
                if (! $staged) {
                    $category = $kind === 'spouse' ? 'missing_spouse' : 'missing_parent';
                    $counts[$category] = ($counts[$category] ?? 0) + 1;
                    $warnings[] = $kind === 'spouse' ? 'تعذّر العثور على سجل الزوج أو الزوجة.' : 'تعذّر العثور على سجل أحد الوالدين.';
                } elseif ($relative) {
                    $conflict = DB::table('beneficiary_kinships as k')->join('beneficiaries as b', 'b.id', '=', 'k.beneficiary_id')
                        ->where('k.organization_id', $org)->where('b.national_id', $row->national_id)
                        ->where('k.kind', $kind)->where('k.relative_id', '!=', $relative->id)->exists();
                    if ($conflict) {
                        $counts['conflict'] = ($counts['conflict'] ?? 0) + 1;
                        $warnings[] = 'توجد قرابة مختلفة مسجّلة بالفعل.';
                    }
                }
            }
            if ($row->source_sheet === 'children') {
                [$category,$note] = self::motherSuggestion($org, $row->national_id, $data['kinships'] ?? [], $spouseClaims, preview: true);
                DB::table('import_rows')->where('id', $row->id)->update(['mother_resolution' => $note]);
                if (in_array($category, ['missing_parent', 'conflict'], true)) {
                    $counts[$category] = ($counts[$category] ?? 0) + 1;
                    $warnings[] = $note;
                }
            }
            if ($warnings) {
                DB::table('import_rows')->where('id', $row->id)->update(['relationship_issue' => implode("\n", $warnings)]);
            }
        }

        return $counts;
    }

    public static function applyRelations(string $org, string $batch, ?User $actor): array
    {
        $stats = ['linked' => 0, 'unresolved' => 0, 'inferred_mothers' => 0];
        $claims = self::spouseClaims($batch, true);
        $query = DB::table('import_rows')->where('import_batch_id', $batch)->whereNotNull('source_sheet')->whereIn('result', ['created', 'updated']);
        $kinships = app(KinshipService::class);

        // Spouses are resolved first so a later row can safely establish who the father's spouse is.
        foreach ((clone $query)->lazyById(500, 'line') as $row) {
            $data = json_decode($row->data, true);
            if (! empty($data['kinships']['spouse'])) {
                $identity = $data['kinships']['spouse'];
                $person = Beneficiary::where('organization_id', $org)->where('national_id', $row->national_id)->firstOrFail();
                $warnings = self::link($org, $person, 'spouse', $identity, $kinships, $actor, $stats);
                DB::table('import_rows')->where('id', $row->id)->update(['relationship_issue' => $warnings]);
            }
        }
        foreach ((clone $query)->lazyById(500, 'line') as $row) {
            $data = json_decode($row->data, true);
            $relations = array_intersect_key($data['kinships'] ?? [], ['father' => true, 'mother' => true]);
            if (! $relations && $row->source_sheet !== 'children') {
                continue;
            }
            $person = Beneficiary::where('organization_id', $org)->where('national_id', $row->national_id)->firstOrFail();
            $warnings = ! empty($data['kinships']['spouse']) && $row->relationship_issue ? [$row->relationship_issue] : [];
            $reason = null;
            foreach ($relations as $role => $identity) {
                if ($error = self::link($org, $person, $role, $identity, $kinships, $actor, $stats)) {
                    $warnings[] = $error;
                }
                if ($role === 'mother') {
                    $reason = $error ? self::explicitMotherFailure() : self::explicitMotherSuccess();
                }
            }
            if ($row->source_sheet === 'children' && ! isset($relations['mother'])) {
                [$category,$reason,$mother] = self::motherSuggestion($org, $row->national_id, $relations, $claims);
                if ($mother && ! $warnings && $category === 'inferred') {
                    $error = self::link($org, $person, 'mother', $mother, $kinships, $actor, $stats);
                    if ($error) {
                        $reason = $error;
                        $warnings[] = $error;
                    } else {
                        $stats['inferred_mothers']++;
                    }
                } elseif ($category !== 'recorded') {
                    if ($mother && $warnings) {
                        $reason = self::unresolvedMother();
                    }
                    $stats['unresolved']++;
                    $warnings[] = $reason;
                }
            }
            DB::table('import_rows')->where('id', $row->id)->update([
                'mother_resolution' => $reason, 'relationship_issue' => $warnings ? implode("\n", $warnings) : null,
            ]);
        }
        if (! $stats['inferred_mothers']) {
            unset($stats['inferred_mothers']);
        }

        return $stats;
    }

    private static function spouseClaims(string $batch, bool $applied): array
    {
        $claims = [];
        foreach (DB::table('import_rows')->where('import_batch_id', $batch)->whereNotNull('source_sheet')
            ->when($applied, fn ($q) => $q->whereIn('result', ['created', 'updated']), fn ($q) => $q->whereIn('status', ['new', 'exists_diff', 'exists_same']))
            ->lazyById(500, 'line') as $row) {
            $identity = json_decode($row->data, true)['kinships']['spouse'] ?? null;
            if ($identity) {
                $claims[$row->national_id][$identity] = true;
                $claims[$identity][$row->national_id] = true;
            }
        }

        return $claims;
    }

    private static function motherSuggestion(string $org, string $child, array $relations, array $claims, bool $preview = false): array
    {
        if (isset($relations['mother'])) {
            return ['explicit', self::explicitMotherSuccess(), null];
        }
        $children = Beneficiary::where('organization_id', $org)->where('national_id', $child)->value('id');
        if ($children && DB::table('beneficiary_kinships')->where('organization_id', $org)->where('beneficiary_id', $children)->where('kind', 'mother')->exists()) {
            return ['recorded', self::recordedMother(), null];
        }
        $father = $relations['father'] ?? null;
        if (! $father) {
            return ['missing_parent', self::noFather(), null];
        }
        $parent = Beneficiary::where('organization_id', $org)->where('national_id', $father)->first();
        $candidates = collect(array_keys($claims[$father] ?? []))->map(fn ($id) => (string) $id);
        $registered = collect();
        if ($parent && ! in_array($parent->marital_status, ['divorced', 'widowed'], true)) {
            $registered = DB::table('beneficiary_kinships as kin')->join('beneficiaries as spouse', 'spouse.id', '=', 'kin.relative_id')
                ->where('kin.organization_id', $org)->where('kin.beneficiary_id', $parent->id)->where('kin.kind', 'spouse')
                ->whereNull('spouse.deleted_at')->where(fn ($q) => $q->whereNull('spouse.gender')->orWhere('spouse.gender', 'female'))
                ->pluck('spouse.national_id');
        }
        $combined = $candidates->merge($registered)->uniqueStrict()->values();
        if ($combined->count() > 1 || $combined->containsStrict($child)) {
            return ['conflict', self::ambiguousMother(), null];
        }
        if (! $parent || $registered->count() !== 1) {
            if ($preview && $combined->count() === 1) {
                return ['review', self::pendingMother(), null];
            }

            return ['missing_parent', self::unresolvedMother(), null];
        }

        return ['inferred', self::inferredMother(), $registered->first()];
    }

    private static function link(string $org, Beneficiary $person, string $kind, string $identity, KinshipService $kinships, ?User $actor, array &$stats): ?string
    {
        $relative = Beneficiary::where('organization_id', $org)->where('national_id', $identity)->first();
        if (! $relative) {
            $stats['unresolved']++;

            return $kind === 'spouse' ? self::missingSpouse() : self::missingParent();
        }
        try {
            $kinships->link($person, $relative, $kind, $actor);
            $stats['linked']++;

            return null;
        } catch (ValidationException $exception) {
            $stats['unresolved']++;

            return $exception->validator->errors()->first();
        }
    }

    private static function explicitMotherSuccess(): string
    {
        return 'صلة الأم مبنية على رقم الهوية المدخل صراحةً.';
    }

    private static function explicitMotherFailure(): string
    {
        return 'تعذّر ربط الأم المحددة صراحةً؛ راجع رقم هويتها.';
    }

    private static function recordedMother(): string
    {
        return 'الأم موجودة في سجل القرابة الحالي.';
    }

    private static function noFather(): string
    {
        return 'تعذّر تحديد الأم؛ أدخل رقم هوية الأب أو الأم.';
    }

    private static function ambiguousMother(): string
    {
        return 'الأم غير مؤكدة لوجود أكثر من قرينة زواج أو تعارض في القرابة. أدخل هوية الأم صراحةً.';
    }

    private static function pendingMother(): string
    {
        return 'توجد زوجة واحدة في المصنف ويمكن التحقق منها بعد التأكيد.';
    }

    private static function unresolvedMother(): string
    {
        return 'تعذّر تحديد الأم من زوجة مسجلة بصورة فريدة. أدخل هوية الأم صراحةً.';
    }

    private static function inferredMother(): string
    {
        return 'حُلّت صلة الأم اعتمادًا على الزوجة الوحيدة المسجلة للأب.';
    }

    private static function missingSpouse(): string
    {
        return 'تعذّر العثور على سجل الزوج أو الزوجة.';
    }

    private static function missingParent(): string
    {
        return 'تعذّر العثور على سجل أحد الوالدين.';
    }
}
