<?php

namespace App\Modules\Imports\Services;

use App\Modules\Geo\Models\Area;
use Illuminate\Support\Collection;

class WorkbookLocations
{
    private Collection $children;
    private Collection $roots;
    private array $names = [];

    public function __construct(string $organization)
    {
        $places = Area::where('organization_id', $organization)->where('is_active', true)
            ->whereNull('merged_into_id')->orderBy('name')->orderBy('id')->get()->groupBy('parent_id');
        $reachable = collect();
        $queue = new \SplQueue();
        foreach ($places->get('', []) as $place) {
            $queue->enqueue($place);
        }
        while (!$queue->isEmpty()) {
            $place = $queue->dequeue();
            $reachable->put($place->id, $place);
            foreach ($places->get($place->id, []) as $child) {
                $queue->enqueue($child);
            }
        }
        $this->children = $reachable->groupBy('parent_id');
        $cities = $reachable->where('level', 'city');
        $coveredRoots = [];
        foreach ($cities as $city) {
            $root = $city;
            while ($root->parent_id !== null) {
                $root = $reachable->get($root->parent_id);
            }
            $coveredRoots[$root->id] = true;
        }
        $this->roots = $cities->merge($reachable->whereNull('parent_id')->reject(fn ($root) => isset($coveredRoots[$root->id])));
    }

    public function branches(bool $english): array
    {
        $label = fn ($area) => $english && filled($area->name_en) ? $area->name_en : $area->name;
        $branches = [];
        foreach ($this->roots as $city) {
            $cityLabel = $label($city);
            if ($this->match($this->roots, $cityLabel, '')?->id !== $city->id) {
                continue;
            }
            $branches[$cityLabel] = [];
            $neighborhoods = $this->children->get($city->id, collect());
            foreach ($neighborhoods as $neighborhood) {
                $name = $label($neighborhood);
                if ($this->match($neighborhoods, $name, $city->id)?->id !== $neighborhood->id) {
                    continue;
                }
                $areas = $this->children->get($neighborhood->id, collect());
                $branches[$cityLabel][$name] = $areas->filter(fn ($area) => $this->match($areas, $label($area), $neighborhood->id)?->id === $area->id)
                    ->map($label)->values()->all();
            }
        }

        return $branches;
    }

    public function resolve(array $data): array
    {
        $choices = $this->roots;
        $place = null;
        $missingParent = false;
        foreach (['city', 'neighborhood', 'area'] as $field) {
            $name = trim((string) ($data[$field] ?? ''));
            if ($name === '') {
                $missingParent = true;
                continue;
            }
            if ($missingParent) {
                return [null, 'أدخل المستويات الجغرافية السابقة بالترتيب.'];
            }
            $place = $this->match($choices, $name, $place?->id ?? '');
            if (!$place) {
                return [null, 'المدينة أو الحي أو المنطقة غير مطابقة بشكل فريد للتسلسل المسجل.'];
            }
            $choices = $this->children->get($place->id, collect());
        }

        return [$place, null];
    }

    private function match(Collection $options, string $input, string $branch): ?Area
    {
        if (!isset($this->names[$branch])) {
            $names = [];
            foreach ($options as $area) {
                foreach (array_unique(array_filter([mb_strtolower($area->name), mb_strtolower((string) $area->name_en)])) as $key) {
                    $names[$key] = array_key_exists($key, $names) ? null : $area;
                }
            }
            $this->names[$branch] = $names;
        }

        return $this->names[$branch][mb_strtolower($input)] ?? null;
    }
}
