<?php

namespace App\Modules\Geo\Services;

use App\Modules\Core\Models\Center;
use App\Modules\Geo\Models\Area;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AreaService
{
    public function create(string $organizationId, string $level, string $name, string $code, ?string $parentId = null): Area
    {
        if ($parentId !== null) {
            $parent = Area::findOrFail($parentId);
            if ($parent->organization_id !== $organizationId) {
                throw new InvalidArgumentException('Parent area belongs to another organization.');
            }
        }

        return Area::create([
            'organization_id' => $organizationId,
            'parent_id' => $parentId,
            'level' => $level,
            'name' => $name,
            'code' => $code,
        ]);
    }

    /** Map an area to a center (same organization only). Optionally make it the area's default center. */
    public function mapCenter(Area $area, Center $center, bool $default = false): void
    {
        if ($area->organization_id !== $center->organization_id) {
            throw new InvalidArgumentException('Area and center belong to different organizations.');
        }

        DB::transaction(function () use ($area, $center, $default) {
            if ($default) {
                DB::table('area_center')->where('area_id', $area->id)->update(['is_default' => false]);
            }
            $area->centers()->syncWithoutDetaching([$center->id => ['is_default' => $default]]);
            if ($default) {
                $area->centers()->updateExistingPivot($center->id, ['is_default' => true]);
            }
        });
    }

    /** Default center of the area, or the nearest ancestor's default. */
    public function defaultCenter(Area $area): ?Center
    {
        for ($a = $area; $a !== null; $a = $a->parent) {
            $c = $a->centers()->wherePivot('is_default', true)->first();
            if ($c) {
                return $c;
            }
        }

        return null;
    }
}
