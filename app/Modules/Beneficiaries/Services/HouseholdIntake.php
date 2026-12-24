<?php

namespace App\Modules\Beneficiaries\Services;

use App\Models\User;
use App\Modules\Access\Services\AccessService;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Beneficiaries\Models\HouseholdResident;
use App\Modules\Core\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HouseholdIntake
{
    public function validate(Request $request): array
    {
        $data = $request->validate([
            'national_id'=>'required|string|max:30', 'name'=>'nullable|string|max:200',
            'relationship'=>'nullable|string|max:50', 'gender'=>'nullable|in:male,female', 'phone'=>'nullable|string|max:30',
            'date_of_birth'=>['nullable','date_format:Y-m-d','before_or_equal:'.\App\Support\OperationalDate::today()],
            'transfer'=>'nullable|boolean', 'head'=>'nullable|boolean',
        ]);
        $data['national_id'] = BeneficiaryService::normalizeNationalId($data['national_id']);
        $data['relationship'] = FamilyRelationships::normalize($data['relationship'] ?? null);

        return $data;
    }

    public function add(Household $household, array $data, User $actor, bool $allowTransfer = false): void
    {
        DB::transaction(function () use ($household, $data, $actor, $allowTransfer) {
            $org = $household->organization_id;
            Organization::whereKey($org)->lockForUpdate()->firstOrFail();
            $id = $data['national_id'];
            $beneficiary = Beneficiary::withTrashed()->where('organization_id', $org)->where('national_id', $id)->first();
            $resident = HouseholdResident::where('organization_id', $org)->where('national_id', $id)->whereNull('left_at')->lockForUpdate()->first();
            $relationship = $data['relationship'] ?? $resident?->relationship;
            $head = ($data['head'] ?? false) || $relationship === 'head';
            FamilyRelationships::validateGender($relationship, $beneficiary?->gender ?? $data['gender'] ?? null);
            if ($resident && $resident->household_id !== $household->id) {
                $this->invalid('national_id', 'هذا الشخص عضو في أسرة أخرى. راجع عضويته الحالية أولًا.');
            }
            if (in_array($relationship, ['father','mother','husband'], true)
                && ($household->currentMembers()->where('relationship', $relationship)->exists()
                    || $household->currentResidents()->where('relationship', $relationship)->where('national_id','!=',$id)->exists())) {
                $this->invalid('relationship', 'صلة القرابة المختارة مسجلة بالفعل في هذه الأسرة.');
            }
            if ($beneficiary) {
                if ($beneficiary->trashed()) {
                    $this->invalid('national_id', 'استعد سجل المستفيد المؤرشف أولًا.');
                }
                if ($beneficiary->marital_status === 'married' && in_array($relationship, ['son','daughter'], true)) {
                    $this->invalid('relationship', 'للمستفيد المتزوج أسرة مستقلة عن أسرة الأب.');
                }
                $current = $beneficiary->currentMembership()->first();
                $families = app(HouseholdService::class);
                if ($current && $current->household_id !== $household->id) {
                    if (!$allowTransfer || !($data['transfer'] ?? true)) {
                        $this->invalid('national_id', 'هذا الشخص عضو في أسرة أخرى. راجع عضويته الحالية أولًا.');
                    }
                    $families->transfer($beneficiary, $household, $actor, $head ? null : $relationship);
                    if ($head) {
                        $families->setHead($household, $beneficiary, $actor);
                    }
                } elseif (!$current) {
                    $families->addMember($household, $beneficiary, $head, $head ? null : $relationship, $actor);
                } elseif (!$resident) {
                    $this->invalid('national_id', 'هذا الشخص عضو حالي في الأسرة.');
                }
                if ($resident) {
                    $resident->update(['left_at'=>now(),'linked_beneficiary_id'=>$beneficiary->id]);
                    app(AccessService::class)->audit($actor, $org, 'household.resident_linked', 'Household', $household->id,
                        ['resident_id'=>$resident->id], ['beneficiary_id'=>$beneficiary->id]);
                }
                return;
            }
            if ($resident || $head || !$relationship || empty($data['name'])) {
                $field = $resident || (!$relationship && empty($data['name'])) ? 'national_id' : ($head || !$relationship ? 'relationship' : 'name');
                $this->invalid($field, $resident ? 'هذا الشخص عضو حالي في الأسرة.' :
                    ($head ? 'تعيين رب الأسرة يتطلب سجل مستفيد.' : 'أدخل اسم العضو واختر صلة القرابة.'));
            }
            $person = HouseholdResident::create(array_intersect_key($data, array_flip(['national_id','name','name_ar','name_en','phone','gender','date_of_birth','parent_beneficiary_id']))
                + ['organization_id'=>$org,'household_id'=>$household->id,'relationship'=>$relationship]);
            app(AccessService::class)->audit($actor, $org, 'household.resident_added', 'Household', $household->id, null, ['resident_id'=>$person->id]);
        }, 3);
    }

    public function remove(Household $household, string $id, User $actor): void
    {
        DB::transaction(function () use ($household,$id,$actor) {
            Organization::whereKey($household->organization_id)->lockForUpdate()->firstOrFail();
            $resident=$household->currentResidents()->whereKey($id)->lockForUpdate()->firstOrFail();
            $resident->update(['left_at'=>now()]);
            app(AccessService::class)->audit($actor, $household->organization_id, 'household.resident_removed', 'Household', $household->id, ['resident_id'=>$id]);
        });
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => __($message)]);
    }
}
