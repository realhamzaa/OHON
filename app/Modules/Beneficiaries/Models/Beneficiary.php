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

    protected $fillable = ['organization_id', 'beneficiary_number', 'full_name', 'national_id', 'phone', 'gender', 'date_of_birth', 'is_active', 'override_area_id', 'override_address_line'];

    protected $casts = ['is_active' => 'boolean', 'date_of_birth' => 'date'];

    public function memberships(): HasMany { return $this->hasMany(HouseholdMember::class); }
    public function currentMembership()
    {
        return $this->hasOne(HouseholdMember::class)->whereNull('left_at');
    }
    public function histories(): HasMany { return $this->hasMany(BeneficiaryHistory::class); }
}
