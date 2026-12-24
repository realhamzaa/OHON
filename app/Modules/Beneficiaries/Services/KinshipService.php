<?php

namespace App\Modules\Beneficiaries\Services;

use App\Models\User;
use App\Modules\Access\Services\AccessService;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Core\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class KinshipService
{
    public const KINDS = ['father', 'mother', 'spouse'];

    public function __construct(private AccessService $audit) {}

    public function link(Beneficiary $person, Beneficiary $relative, string $kind, ?User $actor): void
    {
        if (!in_array($kind, self::KINDS, true) || $person->organization_id !== $relative->organization_id || $person->is($relative)) {
            $this->fail('علاقة القرابة غير صالحة.');
        }
        DB::transaction(function () use ($person, $relative, $kind, $actor) {
            $org = $person->organization_id;
            Organization::whereKey($org)->lockForUpdate()->firstOrFail();
            $edges = DB::table('beneficiary_kinships')->where('organization_id', $org);
            $current = (clone $edges)->where('beneficiary_id', $person->id)->where('kind', $kind)->first();
            if ($current?->relative_id === $relative->id) {
                return;
            }
            if ($current) {
                $this->fail('توجد علاقة مختلفة مسجّلة لهذا الدور.');
            }

            if ($kind === 'spouse') {
                if ((clone $edges)->where('beneficiary_id', $relative->id)->where('kind', 'spouse')->exists()
                    || $this->hasAncestor($org, $person->id, $relative->id) || $this->hasAncestor($org, $relative->id, $person->id)) {
                    $this->fail('تتعارض علاقة الزواج مع علاقة موجودة.');
                }
                $this->insert($org, $relative->id, $person->id, $kind, $actor);
            } else {
                if ((clone $edges)->where('beneficiary_id', $person->id)->where('relative_id', $relative->id)->exists()
                    || $this->hasAncestor($org, $relative->id, $person->id)) {
                    $this->fail('تتعارض صلة الوالد مع علاقة موجودة أو تنشئ حلقة نسب.');
                }
            }
            $this->insert($org, $person->id, $relative->id, $kind, $actor);
            $households = app(HouseholdService::class);
            if ($kind === 'father' || $kind === 'spouse') {
                $households->separateIfSharingFather($person->refresh(), $actor);
            }
            $households->separateIfSharingFather($relative->refresh(), $actor);
            $this->audit->audit($actor, $org, 'beneficiary.kinship_linked', 'Beneficiary', $person->id, null, ['relative_id' => $relative->id, 'kind' => $kind]);
        });
    }

    public function relatives(Beneficiary $person)
    {
        return DB::table('beneficiary_kinships as k')->join('beneficiaries as b', 'b.id', '=', 'k.relative_id')
            ->where('k.organization_id', $person->organization_id)->where('k.beneficiary_id', $person->id)
            ->whereNull('b.deleted_at')->get(['k.kind', 'b.id', 'b.full_name'])->keyBy('kind');
    }

    public function children(Beneficiary $person)
    {
        return DB::table('beneficiary_kinships as k')->join('beneficiaries as b', 'b.id', '=', 'k.beneficiary_id')
            ->where('k.organization_id', $person->organization_id)->where('k.relative_id', $person->id)
            ->whereIn('k.kind', ['father', 'mother'])->whereNull('b.deleted_at')
            ->orderBy('b.full_name')->orderBy('b.id')->simplePaginate(15, ['b.id', 'b.full_name'], 'children');
    }

    private function hasAncestor(string $org, string $person, string $candidate): bool
    {
        return DB::selectOne(
            "WITH RECURSIVE ancestry(id) AS (
                SELECT relative_id FROM beneficiary_kinships WHERE organization_id = ? AND beneficiary_id = ? AND kind IN ('father','mother')
                UNION
                SELECT k.relative_id FROM beneficiary_kinships k JOIN ancestry a ON k.beneficiary_id = a.id
                WHERE k.organization_id = ? AND k.kind IN ('father','mother')
            ) SELECT id FROM ancestry WHERE id = ? LIMIT 1",
            [$org, $person, $org, $candidate],
        ) !== null;
    }

    private function insert(string $org, string $person, string $relative, string $kind, ?User $actor): void
    {
        DB::table('beneficiary_kinships')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $org, 'beneficiary_id' => $person,
            'relative_id' => $relative, 'kind' => $kind, 'recorded_by' => $actor?->id, 'created_at' => now(),
        ]);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['relative_id' => $message]);
    }
}
