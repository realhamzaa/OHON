<?php

namespace App\Modules\Geo\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Area extends Model
{
    use HasUuids;

    protected $fillable = ['organization_id', 'parent_id', 'level', 'name', 'name_en', 'code', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function displayName(): string
    {
        return app()->isLocale('en') && filled($this->name_en) ? $this->name_en : $this->name;
    }

    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_id');
    }

    public function parent(): BelongsTo { return $this->belongsTo(self::class, 'parent_id'); }
    public function children(): HasMany { return $this->hasMany(self::class, 'parent_id'); }
    public function centers(): BelongsToMany
    {
        return $this->belongsToMany(\App\Modules\Core\Models\Center::class, 'area_center')->withPivot('is_default');
    }
}
