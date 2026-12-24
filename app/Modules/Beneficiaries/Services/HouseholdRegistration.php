<?php

namespace App\Modules\Beneficiaries\Services;

use App\Models\User;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Beneficiaries\Models\HouseholdMember;
use App\Modules\Core\Models\Organization;
use App\Modules\Geo\Models\Area;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HouseholdRegistration
{
    public function __construct(private HouseholdService $households, private BeneficiaryService $beneficiaries) {}

    public function create(string $organization, array $data, User $actor): Household
    {
        return DB::transaction(function () use ($organization, $data, $actor) {
            Organization::whereKey($organization)->lockForUpdate()->firstOrFail();
            $code = $data['code'] ?? null;
            if ($code && Household::withTrashed()->where('organization_id', $organization)->where('code', $code)->exists()) {
                throw ValidationException::withMessages(['code' => 'مرجع الأسرة مستخدم مسبقًا.']);
            }
            $ids = collect($data['members'])->where('kind', 'existing')->pluck('id');
            $people = Beneficiary::where('organization_id', $organization)->whereKey($ids->all())
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $occupied = HouseholdMember::where('organization_id', $organization)->whereIn('beneficiary_id', $ids)
                ->whereNull('left_at')->pluck('beneficiary_id')->flip();
            $household = Household::create([
                'organization_id' => $organization,
                'code' => $code ?? app(\App\Modules\Core\Services\PublicReference::class)->next($organization, 'household'),
                'name' => $data['name'] ?? null,
                'phone' => $data['phone'] ?? null,
            ]);
            $area = Area::where('organization_id', $organization)->where('is_active', true)->findOrFail($data['area_id']);
            $this->households->changeAddress($household, $area, $data['address_line'] ?? null, $actor);
            foreach ($data['members'] as $index => $row) {
                $isHead = (string) $index === (string) $data['head'];
                if ($row['kind'] === 'new') {
                    try {
                        if (!$isHead) {
                            $id = BeneficiaryService::normalizeNationalId($row['national_id'] ?? '');
                            if ($id === '' || Beneficiary::withTrashed()->where('organization_id', $organization)->where('national_id', $id)->exists()) {
                                throw ValidationException::withMessages(['national_id' => 'الهوية مكرّرة أو غير صالحة. ابحث عن السجل الموجود لاختياره.']);
                            }
                            $names = BeneficiaryNames::changes($row);
                            app(HouseholdIntake::class)->add($household, [
                                'national_id' => $id, 'name' => $names['full_name'], 'name_ar' => $names['full_name_ar'] ?? null,
                                'name_en' => $names['full_name_en'] ?? null, 'phone' => $row['phone'] ?? null,
                                'relationship' => FamilyRelationships::normalize($row['relationship'] ?? null),
                            ], $actor);
                            continue;
                        }
                        $person = $this->beneficiaries->create($organization, $row, $actor);
                    } catch (ValidationException $exception) {
                        $errors = $exception->errors();
                        $memberErrors = [];
                        foreach ($errors as $field => $messages) {
                            $memberErrors["members.{$index}.{$field}"] = $messages;
                        }
                        throw ValidationException::withMessages($memberErrors);
                    }
                    $override = $row['override_area_id'] ?? null;
                    $line = $row['override_address_line'] ?? null;
                    if ($override !== null || $line !== null) {
                        $ownArea = $override === null ? null : Area::where('organization_id', $organization)
                            ->where('is_active', true)->findOrFail($override);
                        $this->households->setOverride($person, $ownArea, $line);
                    }
                } else {
                    $person = $people->pull($row['id']);
                    if (! $person || $occupied->has($row['id'])) {
                        throw ValidationException::withMessages(["members.{$index}.id" => 'المستفيد غير متاح أو مكرّر أو عضو في أسرة أخرى.']);
                    }
                }
                $this->households->addMember($household, $person, $isHead, $row['relationship'] ?? null, $actor);
            }

            return $household;
        }, 3);
    }
}
