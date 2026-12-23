<?php

namespace App\Modules\Beneficiaries\Services;

use App\Modules\Beneficiaries\Models\Beneficiary;
use Illuminate\Database\Eloquent\Builder;

class RegistrySearch
{
    public function order(Builder $query, string $field): Builder
    {
        if ($field === 'name') {
            $query->orderByRaw($this->nameExpression());
        }

        return $query->orderBy('beneficiary_number');
    }

    private function nameExpression(string $column = 'full_name'): string
    {
        $collation = $this->postgres() ? '"C"' : 'NOCASE';

        return "lower({$column}) COLLATE {$collation}";
    }

    private function postgres(): bool
    {
        return (new Beneficiary())->getConnection()->getDriverName() === 'pgsql';
    }

    public function query(string $org, string $term, string $field = 'any', ?string $area = null): Builder
    {
        $query = Beneficiary::where('beneficiaries.organization_id', $org);
        if ($area !== null) {
            $ids = \App\Modules\Geo\Models\Area::where('organization_id', $org)
                ->where(fn ($areas) => $areas->whereKey($area)->orWhere('merged_into_id', $area))->pluck('id');
            $query->where(function ($q) use ($org, $ids) {
                $q->whereIn('override_area_id', $ids)->orWhere(function ($q) use ($org, $ids) {
                    $q->whereNull('override_area_id')->whereNull('override_address_line')
                        ->whereIn('beneficiaries.id', function ($rows) use ($org, $ids) {
                            $rows->from('household_addresses as ha')
                                ->join('household_members as hm', 'hm.household_id', '=', 'ha.household_id')
                                ->where('ha.organization_id', $org)->where('hm.organization_id', $org)
                                ->whereIn('ha.area_id', $ids)->whereNull('ha.valid_to')->whereNull('hm.left_at')
                                ->select('hm.beneficiary_id');
                        });
                });
            });
        }
        $term = trim($term);
        if ($term === '') {
            return $query;
        }
        $id = BeneficiaryService::normalizeNationalId($term);
        $prefix = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)) . '%';

        $matchName = function ($names) use ($prefix) {
            foreach (['full_name', ...BeneficiaryNames::LANGUAGES] as $column) {
                $names->orWhereRaw($this->nameExpression($column)." LIKE ? ESCAPE '!'", [$prefix]);
            }
        };

        return match ($field) {
            'identity', 'qr' => $query->where('national_id', $id),
            'number' => $query->where('beneficiary_number', strtoupper($term)),
            'phone' => $query->where('phone', $term),
            'household' => $query->whereIn('beneficiaries.id', function ($rows) use ($org, $term) {
                $rows->from('households as h')->join('household_members as hm', 'hm.household_id', '=', 'h.id')
                    ->where('h.organization_id', $org)->where('hm.organization_id', $org)->where('h.code', $term)
                    ->whereNull('h.deleted_at')->whereNull('hm.left_at')->select('hm.beneficiary_id');
            }),
            'name' => $query->where($matchName),
            default => $query->where(fn ($q) => $q->where('national_id', $id)
                ->orWhere('beneficiary_number', strtoupper($term))->orWhere('phone', $term)
                ->orWhere($matchName)),
        };
    }
}
