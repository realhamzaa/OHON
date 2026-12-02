<?php

namespace App\Modules\Beneficiaries\Services;

use App\Models\User;
use App\Modules\Access\Services\AccessService;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Models\BeneficiaryHistory;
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

    public function create(string $organizationId, array $data, ?User $actor = null): Beneficiary
    {
        $nid = self::normalizeNationalId((string) ($data['national_id'] ?? ''));
        if ($nid === '') {
            throw ValidationException::withMessages(['national_id' => 'National ID is required.']);
        }

        return DB::transaction(function () use ($organizationId, $data, $nid, $actor) {
            // Lock the organization row so beneficiary numbers are generated one at a time.
            Organization::whereKey($organizationId)->lockForUpdate()->firstOrFail();

            if (Beneficiary::withTrashed()->where('organization_id', $organizationId)->where('national_id', $nid)->exists()) {
                throw ValidationException::withMessages(['national_id' => 'A beneficiary with this national ID already exists in this organization.']);
            }

            $next = Beneficiary::withTrashed()->where('organization_id', $organizationId)->count() + 1;

            $b = Beneficiary::create([
                'organization_id' => $organizationId,
                'beneficiary_number' => sprintf('B-%06d', $next),
                'full_name' => $data['full_name'],
                'national_id' => $nid,
                'phone' => $data['phone'] ?? null,
                'gender' => $data['gender'] ?? null,
                'date_of_birth' => $data['date_of_birth'] ?? null,
            ]);

            $this->audit->audit($actor, $organizationId, 'beneficiary.created', 'Beneficiary', $b->id, null, $b->only(['beneficiary_number', 'full_name']));

            return $b;
        });
    }

    /** Update details; the previous values are stored in beneficiary_histories. */
    public function update(Beneficiary $b, array $data, ?User $actor = null): Beneficiary
    {
        $fields = ['full_name', 'national_id', 'phone', 'gender', 'date_of_birth', 'is_active'];
        $changes = array_intersect_key($data, array_flip($fields));

        if (isset($changes['national_id'])) {
            $changes['national_id'] = self::normalizeNationalId($changes['national_id']);
            $dup = Beneficiary::withTrashed()->where('organization_id', $b->organization_id)
                ->where('national_id', $changes['national_id'])->where('id', '!=', $b->id)->exists();
            if ($dup) {
                throw ValidationException::withMessages(['national_id' => 'A beneficiary with this national ID already exists in this organization.']);
            }
        }

        return DB::transaction(function () use ($b, $changes, $actor) {
            $b->fill($changes);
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
            $this->audit->audit($actor, $b->organization_id, 'beneficiary.updated', 'Beneficiary', $b->id, $old, $b->only($dirty));

            return $b;
        });
    }
}
