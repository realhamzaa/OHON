<?php

namespace App\Modules\Beneficiaries\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Household extends Model
{
    use HasUuids, SoftDeletes;

    protected $fillable = ['organization_id', 'code', 'name', 'phone', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function members(): HasMany { return $this->hasMany(HouseholdMember::class); }
    public function currentMembers(): HasMany { return $this->hasMany(HouseholdMember::class)->whereNull('left_at'); }
    public function headMembership(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(HouseholdMember::class)->whereNull('left_at')->where('is_head', true);
    }

    public function residents(): HasMany
    {
        return $this->hasMany(HouseholdResident::class);
    }

    public function currentResidents(): HasMany
    {
        return $this->residents()->whereNull('left_at');
    }

    public function addresses(): HasMany { return $this->hasMany(HouseholdAddress::class); }
    public function currentAddress()
    {
        return $this->hasOne(HouseholdAddress::class)->whereNull('valid_to');
    }
}
