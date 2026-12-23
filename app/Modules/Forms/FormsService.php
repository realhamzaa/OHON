<?php

namespace App\Modules\Forms;

use App\Models\User;
use App\Modules\Access\Services\AccessService;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FormsService
{
    public const TYPES = ['text','textarea','number','date','phone','national_id','select','radio','multi','boolean','beneficiary','geography'];
    public const STEPS = ['draft'=>['published','archived'], 'published'=>['paused','closed'], 'paused'=>['published','closed'], 'closed'=>['archived'], 'archived'=>[]];

    public function __construct(private AccessService $access) {}

    public function definition(array $data): array
    {
        $input = Validator::validate($data, [
            'title' => 'required|string|max:200', 'title_en' => 'nullable|string|max:200',
            'description' => 'nullable|string|max:3000', 'description_en' => 'nullable|string|max:3000',
            'anonymous' => 'nullable|boolean',
        ]);
        $input['anonymous'] = (bool) ($input['anonymous'] ?? false);
        $input['fields'] = json_encode($this->questions($data, $input['anonymous']), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        return $input;
    }

    public function questions(array $data, bool $anonymous, bool $optional = false): array
    {
        $input = Validator::validate($data, [
            'fields' => $optional ? 'sometimes|array|max:40' : 'required|array|min:1|max:40',
            'fields.*.label' => 'required|string|max:160', 'fields.*.label_en' => 'nullable|string|max:160',
            'fields.*.type' => ['required', Rule::in(self::TYPES)], 'fields.*.required' => 'nullable|boolean',
            'fields.*.options' => 'nullable|string|max:3000',
        ]);
        $fields = [];
        foreach (array_values($input['fields'] ?? []) as $index => $row) {
            $options = [];
            if (in_array($row['type'], ['select','radio','multi'], true)) {
                foreach (preg_split('/\R/u', (string) ($row['options'] ?? '')) as $line) {
                    $parts = array_map('trim', explode('|', $line, 2));
                    if ($parts[0] !== '') {
                        $options[] = ['value' => (string) count($options), 'label' => $parts[0], 'label_en' => $parts[1] ?? ''];
                    }
                }
                if (count($options) < 2 || count($options) > 30) {
                    throw ValidationException::withMessages(["fields.{$index}.options" => __('أدخل من خيارين إلى 30 خيارًا.')]);
                }
            }
            if ($anonymous && $row['type'] === 'beneficiary') {
                throw ValidationException::withMessages(['anonymous' => __('يتطلب حقل البحث عن مستفيد تسجيل الدخول.')]);
            }
            $fields[] = ['key' => 'q'.($index + 1), 'label' => $row['label'], 'label_en' => $row['label_en'] ?? '',
                'type' => $row['type'], 'required' => (bool) ($row['required'] ?? false), 'options' => $options];
        }
        return $fields;
    }

    public function submit(object $form, array $input, ?User $user): string
    {
        return DB::transaction(function () use ($form, $input, $user) {
            $form = DB::table('collection_forms')->where('id', $form->id)->lockForUpdate()->first();
            abort_unless($form?->status === 'published' && $form->kind === 'general', 404);
            if ((int) ($input['revision'] ?? 0) !== (int) $form->revision) {
                throw ValidationException::withMessages(['form' => 'تغيّر النموذج. افتح النسخة الحالية ثم أعد الإرسال.']);
            }
            abort_unless($user || $form->anonymous, 403);
            $fields = json_decode($form->fields, true, flags: JSON_THROW_ON_ERROR);
            $answers = $this->answers($form->organization_id, $fields, $input, $user);
            $id = (string) Str::uuid();
            DB::table('collection_submissions')->insert(['id' => $id, 'form_id' => $form->id, 'submitted_by' => $user?->id,
                'revision' => $form->revision, 'fields' => $form->fields, 'answers' => json_encode($answers, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'created_at' => now(), 'updated_at' => now()]);
            $this->access->audit($user, $form->organization_id, 'form.submitted', 'CollectionSubmission', $id);

            return $id;
        });
    }

    public function answers(string $organization, array $fields, array $input, ?User $user = null): array
    {
        $rules = ['answers' => ['nullable','array']];
        $names = [];
        foreach ($fields as $field) {
            $key = 'answers.'.$field['key'];
            $rules[$key] = [$field['required'] ? 'required' : 'nullable'];
            $choices = array_column($field['options'], 'value');
            $rules[$key] = array_merge($rules[$key], match ($field['type']) {
                'text' => ['string','max:250'],
                'textarea' => ['string','max:5000'],
                'number' => ['numeric','between:-1000000000000,1000000000000'],
                'date' => ['date_format:Y-m-d'],
                'phone' => ['string','max:30','regex:/^\+?[\p{Nd}(). -]+$/u'],
                'national_id','beneficiary' => ['string','max:30'],
                'select','radio' => ['string', Rule::in($choices)],
                'multi' => ['array','max:30'],
                'geography' => ['array','max:50'],
                'boolean' => ['string', Rule::in(['yes','no'])],
            });
            if ($field['type'] === 'multi') {
                $rules[$key.'.*'] = ['string','distinct',Rule::in($choices)];
            }
            if ($field['type'] === 'geography') {
                $rules[$key.'.*'] = ['nullable', 'uuid'];
            }
            $names[$key] = app()->isLocale('en') && $field['label_en'] ? $field['label_en'] : $field['label'];
        }
        $validated = Validator::make($input, $rules, [], $names)->validate()['answers'] ?? [];
        $answers = [];
        foreach ($fields as $field) {
            $key = $field['key'];
            $value = $validated[$key] ?? null;
            if ($value !== null && in_array($field['type'], ['national_id','beneficiary'], true)) {
                $value = BeneficiaryService::normalizeNationalId($value);
                if ($field['type'] === 'beneficiary') {
                    abort_unless($user && $this->access->can($user, $organization, 'beneficiaries.view'), 403);
                    $value = Beneficiary::where('organization_id', $organization)->where('national_id', $value)->value('id')
                        ?? throw ValidationException::withMessages(['answers.'.$key => 'المستفيد غير موجود.']);
                }
            }
            if ($field['type'] === 'geography') {
                $address = app(\App\Modules\Geo\Services\AddressService::class);
                $area = $address->resolvePath($organization, $value ?? [], 'answers.'.$key);
                if (!$area && $field['required']) {
                    throw ValidationException::withMessages(['answers.'.$key => __('اختر موقعًا نشطًا من التسلسل الجغرافي الصحيح.')]);
                }
                $value = $area ? ['id' => $area->id, 'label' => $address->label($area->id, null)] : null;
            }
            $answers[$key] = $value;
        }

        return $answers;
    }

    public function answer(array $field, mixed $value): string
    {
        if ($field['type'] === 'geography') {
            return $value['label'] ?? '';
        }
        if ($field['options']) {
            $labels = [];
            foreach ($field['options'] as $option) {
                $labels[$option['value']] = app()->isLocale('en') && $option['label_en'] ? $option['label_en'] : $option['label'];
            }

            return implode(' · ', array_map(fn ($item) => $labels[$item] ?? $item, (array) $value));
        }

        return (string) $value;
    }
}
