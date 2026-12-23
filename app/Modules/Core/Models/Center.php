<?php

namespace App\Modules\Core\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Center extends Model
{
    use HasUuids, SoftDeletes;

    protected $fillable = ['organization_id', 'name', 'code', 'address', 'phone', 'operating_hours', 'notes', 'is_active', 'area_id'];

    protected $casts = ['is_active' => 'boolean'];

    public function area(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Geo\Models\Area::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
