<?php

namespace App\Modules\Geo\Services;

use App\Modules\Core\Models\Center;
use App\Modules\Geo\Models\Area;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AreaService
{
    public const LEVELS = ['governorate' => 'محافظة', 'city' => 'مدينة', 'camp' => 'مخيم', 'neighborhood' => 'حي', 'area' => 'منطقة', 'community' => 'تجمع', 'other' => 'مستوى آخر'];
    public function levels(string $org): array
    {
        $stored = DB::table('organizations')->where('id', $org)->value('geographic_levels');
        $defaults = array_map(fn ($name) => ['name' => $name], self::LEVELS);
        $legacy = Area::where('organization_id', $org)->distinct()->pluck('level')
            ->mapWithKeys(fn ($key) => [$key => ['name' => $key]])->all();

        return (json_decode($stored ?? '{}', true) ?: []) + $defaults + $legacy;
    }

    public function saveLevel(string $org, array $data): void
    {
        DB::transaction(function () use ($org, $data) {
            $row = DB::table('organizations')->where('id', $org)->lockForUpdate()->first();
            $levels = $this->levels($org);
            $key = $data['key'] ?? null;
            if (!$key) {
                $base = \Illuminate\Support\Str::slug(($data['name_en'] ?? null) ?: $data['name'], '_') ?: 'level';
                $base = 'level_'.substr($base, 0, 35);
                $key = $base;
                for ($number = 2; isset($levels[$key]); $number++) {
                    $key = $base.'_'.$number;
                }
            }
            $parent = $data['parent_level'] ?? null;
            for ($next = $parent, $visited = []; $next; $next = $levels[$next]['parent_level'] ?? null) {
                if ($key === $next || isset($visited[$next]) || !isset($levels[$next])) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['parent_level' => __('تسلسل المستويات الجغرافية غير صالح.')]);
                }
                $visited[$next] = true;
            }
            if ($parent && Area::where('organization_id', $org)->where('level', $key)
                ->whereDoesntHave('parent', fn ($query) => $query->where('level', $parent))->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['parent_level' => __('انقل المناطق الموجودة إلى المستوى الأم المطلوب أولًا.')]);
            }

            $custom = json_decode($row->geographic_levels ?? '{}', true) ?: [];
            unset($data['key']);
            $custom[$key] = $data;
            DB::table('organizations')->where('id', $org)->update(['geographic_levels' => json_encode($custom, JSON_THROW_ON_ERROR)]);
        });
    }

    public function save(string $org, array $data, ?Area $existing = null): Area
    {
        return DB::transaction(function () use ($org, $data, $existing) {
            \App\Modules\Core\Models\Organization::whereKey($org)->lockForUpdate()->firstOrFail();
            $existing = $existing ? Area::where('organization_id', $org)->lockForUpdate()->findOrFail($existing->id) : null;
            $level = $data['level'];
            $parentId = array_key_exists('parent_id', $data) ? $data['parent_id'] : $existing?->parent_id;
            $parent = $parentId ? Area::where('organization_id', $org)->find($parentId) : null;
            $levels = $this->levels($org);

            if ($parentId && (!$parent || ((!$parent->is_active || $parent->merged_into_id) && $existing?->parent_id !== $parentId))) {
                throw \Illuminate\Validation\ValidationException::withMessages(['parent_id' => __('اختر منطقة أم نشطة.')]);
            }
            $paths = app(AddressService::class);
            $ancestors = $parent ? $paths->path($org, $parent->id, activeOnly: false) : [];
            if ($parent && (!$ancestors || ($existing && in_array($existing->id, $ancestors, true)))) {
                throw \Illuminate\Validation\ValidationException::withMessages(['parent_id' => __('لا يمكن ربط المنطقة بنفسها أو بأحد فروعها.')]);
            }
            $parentLevel = $levels[$level]['parent_level'] ?? null;
            if ($parentLevel && $parent?->level !== $parentLevel) {
                throw \Illuminate\Validation\ValidationException::withMessages(['parent_id' => __('المنطقة الأم لا تطابق المستوى المحدد.')]);
            }
            if ($existing && $level !== $existing->level) {
                foreach ($existing->children()->distinct()->pluck('level') as $childLevel) {
                    if (isset($levels[$childLevel]['parent_level']) && $levels[$childLevel]['parent_level'] !== $level) {
                        throw \Illuminate\Validation\ValidationException::withMessages(['level' => __('المستوى المحدد لا يتوافق مع المناطق الفرعية.')]);
                    }
                }
            }

            if (($data['is_active'] ?? true) && !$existing?->merged_into_id) {
                $changed = !$existing || $parentId !== $existing->parent_id || $data['name'] !== $existing->name
                    || ($data['name_en'] ?? null) !== $existing->name_en || !$existing->is_active;
                if ($changed) {
                    $this->assertDistinctName($org,$parentId,$data['name'],$data['name_en'] ?? null,$existing);
                }
            }
            if ($existing) {
                $existing->update($data);
                return $existing;
            }
            return Area::create($data + ['organization_id' => $org,
                'code' => app(\App\Modules\Core\Services\PublicReference::class)->next($org, 'area')]);
        });
    }

    private function assertDistinctName(string $org, ?string $parent, string $name, ?string $english, ?Area $existing): void
    {
        $names = array_filter([$this->nameKey($name),$this->nameKey($english)]);
        $siblings = Area::where('organization_id',$org)->where('parent_id',$parent)->where('is_active',true)
            ->when($existing, fn ($query) => $query->where('id','!=',$existing->id))->lazyById(500);
        foreach ($siblings as $sibling) {
            if (array_intersect($names,[$this->nameKey($sibling->name),$this->nameKey($sibling->name_en)])) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'name'=>__('يوجد موقع نشط بالاسم نفسه تحت المنطقة الأم.'),
                ]);
            }
        }
    }

    private function nameKey(?string $name): string
    {
        $name = strtr((string) $name, ['أ'=>'ا','إ'=>'ا','آ'=>'ا','ٱ'=>'ا','ـ'=>'']);
        $name = preg_replace('/[\x{064B}-\x{065F}\x{0670}]/u','',$name);

        return mb_strtolower(trim(preg_replace('/\s+/u',' ',$name)));
    }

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

    public function merge(string $organization, Area $source, Area $target, \App\Models\User $actor): void
    {
        DB::transaction(function () use ($organization, $source, $target, $actor) {
            \App\Modules\Core\Models\Organization::whereKey($organization)->lockForUpdate()->firstOrFail();
            $areas = Area::where('organization_id', $organization)->whereKey([$source->id, $target->id])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $from = $areas->get($source->id);
            $to = $areas->get($target->id);
            if (! $from || ! $to || $from->id === $to->id || $from->level !== $to->level || ! $to->is_active
                || $from->merged_into_id || $from->children()->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'target_id' => 'اختر منطقة نشطة من النوع نفسه. يمكن دمج منطقة بلا مناطق فرعية.',
                ]);
            }
            Area::where('organization_id', $organization)->where('merged_into_id', $from->id)->update(['merged_into_id' => $to->id]);
            $from->forceFill(['is_active' => false, 'merged_into_id' => $to->id])->save();
            app(\App\Modules\Access\Services\AccessService::class)->audit($actor, $organization, 'area.merged', 'Area',
                $from->id, null, ['merged_into_id' => $to->id]);
        });
    }

    /** Default center of the area, or the nearest ancestor's default. */
    public function defaultCenter(Area $area): ?Center
    {
        for ($a = $area->mergedInto ?? $area; $a !== null; $a = $a->parent) {
            $c = $a->centers()->where('centers.is_active',true)->wherePivot('is_default', true)->first();
            if ($c) {
                return $c;
            }
        }

        for ($location = $area->mergedInto ?? $area; $location; $location = $location->parent) {
            $centers = Center::where('organization_id',$area->organization_id)->where('area_id',$location->id)
                ->where('is_active',true)->limit(2)->get();
            if ($centers->count() === 1) {
                return $centers->first();
            }
            if ($centers->count() > 1) {
                return null;
            }
        }

        return null;
    }
}
