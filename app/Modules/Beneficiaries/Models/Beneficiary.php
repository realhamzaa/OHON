<?php

namespace App\Modules\Beneficiaries\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Beneficiary extends Model
{
    use HasUuids, SoftDeletes;

    public function overrideArea(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Modules\Geo\Models\Area::class, 'override_area_id');
    }

    protected $fillable = ['organization_id', 'beneficiary_number', 'full_name', 'full_name_ar', 'full_name_en', 'national_id', 'phone', 'gender', 'date_of_birth', 'marital_status', 'is_active', 'override_area_id', 'override_address_line'];

    protected $casts = ['is_active' => 'boolean', 'date_of_birth' => 'date'];

    public function displayName(): string
    {
        return app()->isLocale('en')
            ? ($this->full_name_en ?? $this->full_name_ar ?? $this->full_name)
            : ($this->full_name_ar ?? $this->full_name_en ?? $this->full_name);
    }

    public function memberships(): HasMany { return $this->hasMany(HouseholdMember::class); }
    public function currentMembership()
    {
        return $this->hasOne(HouseholdMember::class)->whereNull('left_at');
    }
    public function histories(): HasMany { return $this->hasMany(BeneficiaryHistory::class); }
}
