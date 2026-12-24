<?php

namespace App\Modules\Forms;

use App\Models\User;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Services\BeneficiaryNames;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Beneficiaries\Services\HouseholdService;
use App\Modules\Beneficiaries\Services\IntakePolicy;
use App\Modules\Core\Models\Organization;
use App\Modules\Geo\Models\Area;
use App\Modules\Geo\Services\AddressService;
use App\Modules\Portal\Services\PortalService;
use App\Support\OperationalDate;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BeneficiaryRegistration
{
    public const KIND = 'beneficiary_registration';
    public const FIELDS = [
        'full_name_ar' => 'الاسم الرباعي بالعربية', 'full_name_en' => 'الاسم الرباعي بالإنجليزية',
        'date_of_birth' => 'تاريخ الميلاد', 'gender' => 'الجنس', 'marital_status' => 'الحالة الاجتماعية',
        'phone' => 'رقم الجوال', 'area_id' => 'الموقع الجغرافي', 'address_line' => 'العنوان التفصيلي',
        'household_size' => 'عدد أفراد الأسرة', 'spouse_national_id' => 'رقم هوية الزوج أو الزوجة',
    ];

    public const CUSTOMIZABLE_FIELDS = self::FIELDS + ['children' => 'الأبناء'];

    public function __construct(private BeneficiaryService $beneficiaries, private AddressService $addresses,
        private HouseholdService $households, private PortalService $portal, private FormsService $forms, private RegistrationChildren $children, private IntakePolicy $intakePolicy) {}

    public static function schema(object $form): array
    {
        return json_decode($form->fields, true, flags: JSON_THROW_ON_ERROR) + ['hidden' => [], 'questions' => []];
    }

    public function customize(array $input): array
    {
        $settings = Validator::validate($input, [
            'hidden' => 'sometimes|array',
            'hidden.*' => ['distinct', Rule::in(array_keys(self::CUSTOMIZABLE_FIELDS))],
        ]);
        $hidden = $settings['hidden'] ?? [];
        if (array_diff(BeneficiaryNames::LANGUAGES, $hidden) === []) {
            throw ValidationException::withMessages(['hidden' => __('أبقِ حقل اسم واحد على الأقل ظاهرًا.')]);
        }

        return ['hidden' => array_values($hidden), 'questions' => $this->forms->questions($input, anonymous: true, optional: true)];
    }

    public function snapshot(Beneficiary $person): array
    {
        return [
            'full_name_ar' => $person->full_name_ar, 'full_name_en' => $person->full_name_en,
            'date_of_birth' => $person->date_of_birth?->toDateString(), 'gender' => $person->gender,
            'marital_status' => $person->marital_status, 'phone' => $person->phone,
            'area_id' => $person->override_area_id, 'address_line' => $person->override_address_line,
        ];
    }

    public function fingerprint(Beneficiary $person): string
    {
        return hash('sha256', json_encode($this->snapshot($person) + [
            'name' => $person->full_name, 'national_id' => $person->national_id,
            'updated_at' => $person->getRawOriginal('updated_at'), 'active' => $person->is_active,
        ], JSON_THROW_ON_ERROR));
    }

    public function identityIsRegistered(string $organization, string $identity): bool
    {
        return Beneficiary::withTrashed()->where('organization_id', $organization)->where('national_id', $identity)->exists();
    }

    public function verify(string $org, string $identity, string $birth, string $phone, string $ip): ?Beneficiary
    {
        $identity = BeneficiaryService::normalizeNationalId($identity);
        $idLimit = 'registration-identity:'.hash_hmac('sha256',$org.'|'.$identity,config('app.key'));
        $ipLimit = 'registration-ip:'.hash_hmac('sha256',$ip,config('app.key'));
        if (RateLimiter::tooManyAttempts($idLimit,5) || RateLimiter::tooManyAttempts($ipLimit,30)) {
            return null;
        }
        RateLimiter::hit($idLimit,900);
        RateLimiter::hit($ipLimit,900);
        $person = Beneficiary::where('organization_id', $org)->where('national_id', $identity)
            ->where('is_active', true)->first();
        $expectedPhone = $this->phone((string) $person?->phone);
        $phone = $this->phone($phone);
        $birthMatches = hash_equals($person?->date_of_birth?->toDateString() ?? '0000-00-00', $birth);
        $phoneMatches = hash_equals($expectedPhone !== '' ? $expectedPhone : '000000000', $phone);

        return $person && $birthMatches && $phoneMatches && strlen($expectedPhone) >= 7 ? $person : null;
    }

    private function phone(string $value): string
    {
        return PortalService::digits(strtr($value, array_combine(
            preg_split('//u', '٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY), range(0, 9)
        )));
    }

    public function proposal(object $form, string $identity, array $input, ?Beneficiary $person): array
    {
        $schema = self::schema($form);
        $required = $this->intakePolicy->required($form->organization_id);
        $hidden = array_map(static fn ($field) => $field === 'area_id' ? 'geo_path' : $field, array_diff($schema['hidden'], $required));
        $input = Arr::except($input, $hidden);
        $rules = [
            'full_name_ar' => ['nullable','string','max:200'],
            'full_name_en' => ['nullable','string','max:200'],
            'date_of_birth' => ['nullable','date_format:Y-m-d','before_or_equal:'.OperationalDate::today()],
            'gender' => ['nullable','in:male,female'],
            'marital_status' => ['nullable','in:single,married,divorced,widowed'],
            'phone' => ['nullable','string',IntakePolicy::PHONE_RULE],
            'address_line' => ['nullable','string','max:500'],
            'geo_path' => ['nullable','array','max:50'],
            'geo_path.*' => ['nullable','uuid'],
            'household_size' => ['nullable','integer','min:1','max:100'],
            'spouse_national_id' => ['nullable','string',IntakePolicy::IDENTITY_RULE],
        ];
        $maritalStatus = array_key_exists('marital_status', $input) ? $input['marital_status'] : $person?->marital_status;
        if ((array_key_exists('marital_status', $input) || $person) && $maritalStatus !== 'married') {
            unset($input['spouse_national_id']);
        }
        foreach ($required as $field) {
            $rules[$field][0] = 'required';
        }
        $data = Validator::make($input, $rules, [
            'phone.regex'=>__(IntakePolicy::PHONE_MESSAGE), 'spouse_national_id.regex'=>__(IntakePolicy::IDENTITY_MESSAGE),
        ], array_map('__', IntakePolicy::OPTIONAL))->validate();
        $profile = Arr::only($data, ['full_name_ar','full_name_en','date_of_birth','gender','marital_status','phone','address_line']);
        if (!$person || filled($profile['full_name_ar'] ?? null) || filled($profile['full_name_en'] ?? null)) {
            BeneficiaryNames::changes($profile, $person);
        } else {
            unset($profile['full_name_ar'], $profile['full_name_en']);
        }
        if (array_key_exists('geo_path', $data)) {
            $profile['area_id'] = $this->addresses->resolvePath($form->organization_id, $data['geo_path'] ?? [])?->id;
        }
        if ($schema['questions']) {
            $profile['questions'] = $schema['questions'];
            $profile['answers'] = $this->forms->answers($form->organization_id, $schema['questions'], $input);
        }

        $children = $this->children->validate($input, $identity, in_array('date_of_birth', $required, true));
        if ($children) {
            $profile['children'] = $children;
        }

        return $profile + Arr::only($data, ['household_size','spouse_national_id']);
    }

    public function request(object $form, string $identity, array $proposal, ?Beneficiary $person, ?string $baseline): void
    {
        DB::transaction(function () use ($form,$identity,$proposal,$person,$baseline) {
            $published = DB::table('collection_forms')->where('id', $form->id)
                ->where('organization_id', $form->organization_id)->where('kind', self::KIND)
                ->where('status', 'published')->where('revision', $form->revision)->lockForUpdate()->first();
            abort_unless($published,404);
            Organization::whereKey($form->organization_id)->lockForUpdate()->firstOrFail();
            if (!preg_match(IntakePolicy::IDENTITY_REGEX, $identity)) {
                throw ValidationException::withMessages(['national_id'=>__(IntakePolicy::IDENTITY_MESSAGE)]);
            }
            $required = $this->intakePolicy->required($form->organization_id);
            $rules = array_fill_keys($required, 'required');
            if (in_array('date_of_birth', $required, true)) {
                $rules['children.*.date_of_birth'] = 'required';
            }
            $rules['phone'] = [$rules['phone'] ?? 'nullable', 'string', IntakePolicy::PHONE_RULE];
            $rules['spouse_national_id'] = ['nullable', 'string', IntakePolicy::IDENTITY_RULE];
            $rules['children.*.national_id'] = ['required', 'string', IntakePolicy::IDENTITY_RULE];
            Validator::make($proposal, $rules, [
                'phone.regex'=>__(IntakePolicy::PHONE_MESSAGE),
                'spouse_national_id.regex'=>__(IntakePolicy::IDENTITY_MESSAGE),
                'children.*.national_id.regex'=>__(IntakePolicy::IDENTITY_MESSAGE),
            ], array_map('__', IntakePolicy::OPTIONAL))->validate();
            if ($person) {
                $person = Beneficiary::where('organization_id',$form->organization_id)->lockForUpdate()->findOrFail($person->id);
                if (!$person->is_active || $person->national_id !== $identity || !hash_equals($baseline, $this->fingerprint($person))) {
                    throw ValidationException::withMessages(['verification' => __('بيانات السجل تغيّرت. ابدأ التحقق من جديد.')]);
                }
            }
            if (!$person && $this->identityIsRegistered($form->organization_id, $identity)) {
                throw ValidationException::withMessages(['verification' => __('هذه الهوية مسجّلة. أدخلها مرة أخرى للانتقال إلى التحقّق وتعديل البيانات.')]);
            }
            if ($this->portal->hasPending($form->organization_id,$identity,$person !== null)) {
                return;
            }
            $area = !empty($proposal['area_id']) ? Area::where('organization_id',$form->organization_id)->find($proposal['area_id']) : null;
            $this->portal->submit($form->organization_id, $proposal + [
                'type' => $person ? 'update' : 'register', 'national_id' => $identity,
                'full_name' => $proposal['full_name_ar'] ?? $proposal['full_name_en'] ?? $person?->full_name,
                'city_id' => $area?->id,
            ], 'form', null, [
                'form_id' => $form->id, 'registration_data' => json_encode($proposal, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'verified_at' => $person ? now() : null, 'baseline_digest' => $baseline,
                'beneficiary_id' => $person?->id,
                'registration_baseline' => $person ? json_encode($this->snapshot($person), JSON_THROW_ON_ERROR) : null,
            ]);
        }, 3);
    }

    public function attestManualReview(object $request, ?User $actor, ?string $reason): object
    {
        $org = $request->organization_id;
        abort_unless($actor && app(\App\Modules\Access\Services\AccessService::class)->can($actor,$org,'portal.review'),403);
        if ($request->type !== 'register' || blank($reason)) {
            throw ValidationException::withMessages(['reason' => __('اشرح طريقة التحقق اليدوي من الهوية.')]);
        }
        Organization::whereKey($org)->lockForUpdate()->firstOrFail();
        $person = Beneficiary::where('organization_id',$org)->where('national_id',$request->national_id)
            ->where('is_active',true)->lockForUpdate()->first();
        if (!$person) {
            throw ValidationException::withMessages(['request' => __('لا يوجد مستفيد نشط للتحقق يدويًا.')]);
        }
        $metadata = ['type'=>'update','beneficiary_id'=>$person->id,'verified_at'=>now(),
            'registration_baseline'=>json_encode($this->snapshot($person),JSON_THROW_ON_ERROR),
            'baseline_digest'=>$this->fingerprint($person)];
        DB::table('portal_requests')->where('id',$request->id)->update($metadata);
        app(\App\Modules\Access\Services\AccessService::class)->audit($actor,$org,'portal.manual_identity_verified',
            'PortalRequest',$request->id,null,['reason'=>$reason]);

        return (object) array_replace((array) $request,$metadata);
    }

    public function apply(object $request, ?User $actor): Beneficiary
    {
        $org = $request->organization_id;
        Organization::whereKey($org)->lockForUpdate()->firstOrFail();
        $person = Beneficiary::withTrashed()->where('organization_id',$org)
            ->where('national_id',$request->national_id)->lockForUpdate()->first();
        $proposal = json_decode($request->registration_data, true, flags: JSON_THROW_ON_ERROR);
        $profile = Arr::only($proposal, ['full_name_ar','full_name_en','date_of_birth','gender','marital_status','phone']);
        if ($request->type === 'register') {
            if ($person) {
                throw ValidationException::withMessages(['request' => __('الهوية مسجلة. يلزم طلب تحديث موثّق بدل التسجيل.')]);
            }
            $person = $this->beneficiaries->createInTransaction($org, $profile + ['national_id'=>$request->national_id], $actor);
        } else {
            if (!$request->verified_at || !$request->baseline_digest || !$person || $person->trashed() || !$person->is_active
                || $request->beneficiary_id !== $person->id || !hash_equals($request->baseline_digest,$this->fingerprint($person))) {
                throw ValidationException::withMessages(['request' => __('تغيّر السجل منذ تقديم الطلب. اطلب مراجعة جديدة.')]);
            }
            $person = $this->beneficiaries->update($person, $profile, $actor);
        }
        $areaId = array_key_exists('area_id', $proposal) ? $proposal['area_id'] : $person->override_area_id;
        $line = array_key_exists('address_line', $proposal) ? $proposal['address_line'] : $person->override_address_line;
        if ($areaId !== $person->override_area_id || $line !== $person->override_address_line) {
            $area = $areaId ? Area::where('organization_id',$org)->find($areaId) : null;
            if ($areaId && (!$area || (array_key_exists('area_id', $proposal) && !$this->addresses->path($org,$areaId)))) {
                throw ValidationException::withMessages(['request' => __('الموقع المقترح لم يعد متاحًا.')]);
            }
            $this->households->setOverride($person, $area, $line);
        }

        if (!empty($proposal['children'])) {
            abort_unless($actor, 403);
            $this->children->apply($person, $proposal['children'], $actor);
        }

        return $person;
    }
}
