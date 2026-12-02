<?php

namespace App\Modules\Beneficiaries\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class HouseholdAddress extends Model
{
    use HasUuids;

    protected $fillable = ['organization_id', 'household_id', 'area_id', 'address_line', 'valid_from', 'valid_to'];

    protected $casts = ['valid_from' => 'datetime', 'valid_to' => 'datetime'];

    public function area(): BelongsTo { return $this->belongsTo(\App\Modules\Geo\Models\Area::class); }
}
