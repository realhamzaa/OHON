<?php

namespace App\Modules\Geo\Services;

use App\Modules\Geo\Models\Area;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Three-level address on top of the area hierarchy:
 *  1. city / region (area of level "city"), 2. neighborhood (a child area), 3. nearest landmark or center (free text).
 * The stored area_id is the most specific area chosen, so center inheritance and address history keep working.
 */
class AddressService
{
    /** @return array{cities: \Illuminate\Support\Collection, neighborhoods: \Illuminate\Support\Collection} */
    public function options(string $org): array
    {
        $all = Area::where('organization_id', $org)->where('is_active', true)->orderBy('name')->get();
        $cities = $all->where('level', 'city')->values();
        if ($cities->isEmpty()) {
            $cities = $all->whereNull('parent_id')->values();
        }
        $cityIds = $cities->pluck('id')->all();

        return ['cities' => $cities, 'neighborhoods' => $all->whereIn('parent_id', $cityIds)->values()];
    }

    /** Pick the stored area from the form: neighborhood, else city, else a legacy single area_id. */
    public function resolveArea(string $org, ?string $cityId, ?string $neighborhoodId, ?string $areaId = null): ?Area
    {
        $find = fn (?string $id) => $id ? Area::where('organization_id', $org)->find($id) : null;

        if ($neighborhoodId) {
            $n = $find($neighborhoodId);
            if (! $n) {
                throw ValidationException::withMessages(['neighborhood_id' => 'الحي غير موجود.']);
            }
            if ($cityId && $n->parent_id !== $cityId) {
                throw ValidationException::withMessages(['neighborhood_id' => 'هذا الحي لا يتبع المدينة المختارة.']);
            }

            return $n;
        }
        if ($cityId) {
            return $find($cityId) ?? throw ValidationException::withMessages(['city_id' => 'المدينة غير موجودة.']);
        }

        return $find($areaId);
    }

    /** @return array{city: ?string, neighborhood: ?string} names */
    public function parts(?string $areaId): array
    {
        if (! $areaId) {
            return ['city' => null, 'neighborhood' => null];
        }
        $nodes = [];
        for ($a = Area::find($areaId), $i = 0; $a && $i < 8; $a = $a->parent_id ? Area::find($a->parent_id) : null, $i++) {
            $nodes[] = $a;
        }
        if (! $nodes) {
            return ['city' => null, 'neighborhood' => null];
        }
        foreach ($nodes as $idx => $n) {
            if ($n->level === 'city') {
                return ['city' => $n->name, 'neighborhood' => $idx > 0 ? $nodes[$idx - 1]->name : null];
            }
        }

        return ['city' => $nodes[0]->name, 'neighborhood' => null];
    }

    /** "city › neighborhood › landmark" */
    public function label(?string $areaId, ?string $landmark): string
    {
        $p = $this->parts($areaId);

        return implode(' › ', array_filter([$p['city'], $p['neighborhood'], $landmark ? trim($landmark) : null], fn ($x) => $x !== null && $x !== ''));
    }

    /** Names typed in a file: returns [area|null, error|null]. */
    public function resolveByNames(string $org, ?string $city, ?string $neighborhood): array
    {
        $city = trim((string) $city);
        $neighborhood = trim((string) $neighborhood);
        if ($city === '') {
            return [null, $neighborhood !== '' ? 'الحي مكتوب بدون مدينة.' : null];
        }
        $c = Area::where('organization_id', $org)->where('name', $city)->whereIn('level', ['city', 'governorate', 'camp', 'community', 'other'])->first();
        if (! $c) {
            return [null, "المدينة «{$city}» غير موجودة في المناطق."];
        }
        if ($neighborhood === '') {
            return [$c, null];
        }
        $n = Area::where('organization_id', $org)->where('parent_id', $c->id)->where('name', $neighborhood)->first();

        return $n ? [$n, null] : [null, "الحي «{$neighborhood}» غير موجود ضمن «{$city}»."];
    }

    /** beneficiary_id => ['city','neighborhood','landmark'] for current addresses of the organization (own address, else household). */
    public function effectiveMap(string $org): array
    {
        $areas = Area::where('organization_id', $org)->get(['id', 'name', 'level', 'parent_id'])->keyBy('id');
        $partsOf = function (?string $id) use ($areas) {
            $nodes = [];
            for ($a = $areas->get($id), $i = 0; $a && $i < 8; $a = $a->parent_id ? $areas->get($a->parent_id) : null, $i++) {
                $nodes[] = $a;
            }
            foreach ($nodes as $idx => $n) {
                if ($n->level === 'city') {
                    return [$n->name, $idx > 0 ? $nodes[$idx - 1]->name : ''];
                }
            }

            return [$nodes[0]->name ?? '', ''];
        };

        $house = DB::table('household_members')->join('household_addresses', 'household_addresses.household_id', '=', 'household_members.household_id')
            ->where('household_members.organization_id', $org)->whereNull('household_members.left_at')->whereNull('household_addresses.valid_to')
            ->get(['household_members.beneficiary_id as b', 'household_addresses.area_id as a', 'household_addresses.address_line as l'])->keyBy('b');
        $map = [];
        foreach ($house as $b => $row) {
            [$c, $n] = $partsOf($row->a);
            $map[$b] = ['city' => $c, 'neighborhood' => $n, 'landmark' => (string) $row->l];
        }
        foreach (DB::table('beneficiaries')->where('organization_id', $org)->where(fn ($q) => $q->whereNotNull('override_area_id')->orWhereNotNull('override_address_line'))
            ->get(['id', 'override_area_id as a', 'override_address_line as l']) as $row) {
            [$c, $n] = $partsOf($row->a);
            $map[$row->id] = ['city' => $c, 'neighborhood' => $n, 'landmark' => (string) $row->l];
        }

        return $map;
    }
}
