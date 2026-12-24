<?php

namespace App\Modules\Forms;

use App\Models\User;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Beneficiaries\Services\IntakePolicy;
use App\Modules\Beneficiaries\Services\HouseholdIntake;
use App\Modules\Beneficiaries\Services\HouseholdService;
use App\Support\OperationalDate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class RegistrationChildren
{
    public const MAX = 30;

    public function __construct(private HouseholdService $households, private HouseholdIntake $intake) {}

    public function validate(array $input, string $parentIdentity, bool $birthRequired): array
    {
        $fields = Validator::validate($input, [
            'children' => ['sometimes','array','max:'.self::MAX],
            'children.*' => ['required','array:national_id,name_ar,name_en,relationship,date_of_birth'],
            'children.*.national_id' => ['required','string','max:30'],
            'children.*.name_ar' => ['nullable','string','max:200'],
            'children.*.name_en' => ['nullable','string','max:200'],
            'children.*.relationship' => ['required','in:son,daughter'],
            'children.*.date_of_birth' => [$birthRequired ? 'required' : 'nullable','date_format:Y-m-d','before_or_equal:'.OperationalDate::today()],
        ]);
        $children = [];
        $seen = [$parentIdentity => true];
        $errors = [];
        foreach ($fields['children'] ?? [] as $index => $child) {
            $identity = BeneficiaryService::normalizeNationalId($child['national_id']);
            if (!preg_match(IntakePolicy::IDENTITY_REGEX, $identity)) {
                $errors['children.'.$index.'.national_id'] = __(IntakePolicy::IDENTITY_MESSAGE);
            } elseif (isset($seen[$identity])) {
                $errors['children.'.$index.'.national_id'] = __('استخدم رقم هوية مختلفًا لكل فرد.');
            }
            if (blank($child['name_ar'] ?? null) && blank($child['name_en'] ?? null)) {
                $errors['children.'.$index.'.name_ar'] = __('أدخل الاسم بالعربية أو الإنجليزية.');
            }
            $child['national_id'] = $identity;
            $children[] = $child;
            $seen[$identity] = true;
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $children;
    }

    public function apply(Beneficiary $parent, array $children, User $actor): void
    {
        $membership = $parent->currentMembership()->first();
        $household = $membership?->household ?? $this->households->forBeneficiary($parent, $actor);
        foreach ($children as $index => $child) {
            $identity = $child['national_id'];
            $error = 'children.'.($index + 1);
            if (Beneficiary::withTrashed()->where('organization_id', $parent->organization_id)->where('national_id', $identity)->exists()) {
                throw ValidationException::withMessages([$error => __('تعذّر إضافة الفرد :number: له سجل مستفيد منفصل.', ['number' => $index + 1])]);
            }
            if ($household->currentResidents()->where('national_id', $identity)->exists()) {
                continue;
            }
            $relationship = $child['relationship'];
            if ($membership && !$membership->is_head && !in_array($membership->relationship, ['wife','husband'], true)) {
                $relationship = match ($membership->relationship) {
                    'son', 'daughter' => $relationship === 'son' ? 'grandson' : 'granddaughter',
                    default => 'other',
                };
            }

            try {
                $this->intake->add($household, array_replace($child, [
                    'name' => $child['name_ar'] ?? $child['name_en'],
                    'gender' => $child['relationship'] === 'son' ? 'male' : 'female',
                    'relationship' => $relationship,
                    'parent_beneficiary_id' => $parent->id,
                ]), $actor);
            } catch (ValidationException $exception) {
                throw ValidationException::withMessages([
                    $error => __('تعذّر إضافة الفرد :number: :reason', [
                        'number' => $index + 1, 'reason' => $exception->validator->errors()->first(),
                    ]),
                ]);
            }
        }
    }
}
