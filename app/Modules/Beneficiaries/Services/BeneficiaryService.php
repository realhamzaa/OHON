<?php

namespace App\Modules\Beneficiaries\Services;

use App\Models\User;
use App\Modules\Access\Services\AccessService;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Models\BeneficiaryHistory;
use App\Modules\Beneficiaries\Models\HouseholdResident;
use App\Modules\Core\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BeneficiaryService
{
    public function __construct(private AccessService $audit = new AccessService()) {}

    public static function normalizeNationalId(string $id): string
    {
        return preg_replace('/\s+/', '', trim($id));
    }

    public const HOUSEHOLD_MEMBER_MESSAGE = 'رقم الهوية مسجّل لعضو أسرة. استحقاقه يُحسب ضمن أسرته.';

    public function hasActiveResident(string $organizationId, string $nationalId): bool
    {
        return HouseholdResident::where('organization_id', $organizationId)
            ->where('national_id', $nationalId)->whereNull('left_at')->exists();
    }

    public function create(string $organizationId, array $data, ?User $actor = null): Beneficiary
    {
        return DB::transaction(fn () => $this->createInTransaction($organizationId, $data, $actor));
    }

    public function createInTransaction(string $organizationId, array $data, ?User $actor = null): Beneficiary
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Creating a beneficiary requires a database transaction.');
        }
        $nid = self::normalizeNationalId((string) ($data['national_id'] ?? ''));
        if ($nid === '') {
            throw ValidationException::withMessages(['national_id' => 'National ID is required.']);
        }

        // Lock the organization row so beneficiary numbers are generated one at a time.
        Organization::whereKey($organizationId)->lockForUpdate()->firstOrFail();

        if (Beneficiary::withTrashed()->where('organization_id', $organizationId)->where('national_id', $nid)->exists()) {
            throw ValidationException::withMessages(['national_id' => 'A beneficiary with this national ID already exists in this organization.']);
        }

        $this->assertNoActiveResident($organizationId, $nid);
        $reference = app(\App\Modules\Core\Services\PublicReference::class)->next($organizationId, 'beneficiary');


        $names = BeneficiaryNames::changes($data);
        $b = Beneficiary::create([
            'organization_id' => $organizationId,
            'beneficiary_number' => $reference,
            'national_id' => $nid,
            'phone' => $data['phone'] ?? null,
            'gender' => $data['gender'] ?? null,
            'date_of_birth' => $data['date_of_birth'] ?? null,
            'marital_status' => $data['marital_status'] ?? null,
        ] + $names);

        $this->audit->audit($actor, $organizationId, 'beneficiary.created', 'Beneficiary', $b->id, null, $b->only(['beneficiary_number', 'full_name', ...BeneficiaryNames::LANGUAGES]));

        return $b;
    }

    /** Update details; the previous values are stored in beneficiary_histories. */
    public function update(Beneficiary $b, array $data, ?User $actor = null): Beneficiary
    {
        $fields = ['national_id', 'phone', 'gender', 'date_of_birth', 'marital_status', 'is_active'];
        $changes = array_intersect_key($data, array_flip($fields));

        if (isset($changes['national_id'])) {
            $changes['national_id'] = self::normalizeNationalId($changes['national_id']);
            $dup = Beneficiary::withTrashed()->where('organization_id', $b->organization_id)
                ->where('national_id', $changes['national_id'])->where('id', '!=', $b->id)->exists();
            if ($dup) {
                throw ValidationException::withMessages(['national_id' => 'A beneficiary with this national ID already exists in this organization.']);
            }
        }

        return DB::transaction(function () use ($b, $changes, $data, $actor) {
            if (isset($changes['marital_status']) || isset($changes['national_id'])) {
                Organization::whereKey($b->organization_id)->lockForUpdate()->firstOrFail();
            }
            $b = Beneficiary::whereKey($b->id)->lockForUpdate()->firstOrFail();
            if (isset($changes['national_id']) && $changes['national_id'] !== $b->national_id) {
                $this->assertNoActiveResident($b->organization_id, $changes['national_id']);
            }
            $b->fill($changes + BeneficiaryNames::changes($data, $b));
            $dirty = array_keys($b->getDirty());
            if ($dirty === []) {
                return $b;
            }
            $old = array_intersect_key($b->getOriginal(), array_flip($dirty));
            BeneficiaryHistory::create([
                'organization_id' => $b->organization_id,
                'beneficiary_id' => $b->id,
                'changed_by' => $actor?->id,
                'old_values' => array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v, $old),
            ]);
            $b->save();
            if (in_array('marital_status', $dirty, true)) {
                app(HouseholdService::class)->separateIfSharingFather($b, $actor);
            }
            $this->audit->audit($actor, $b->organization_id, 'beneficiary.updated', 'Beneficiary', $b->id, $old, $b->only($dirty));

            return $b;
        });
    }

    private function assertNoActiveResident(string $organizationId, string $nationalId): void
    {
        if ($this->hasActiveResident($organizationId, $nationalId)) {
            throw ValidationException::withMessages(['national_id' => __(self::HOUSEHOLD_MEMBER_MESSAGE)]);
        }
    }
}
