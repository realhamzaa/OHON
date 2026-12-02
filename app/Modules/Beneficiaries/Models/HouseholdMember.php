<?php

namespace App\Modules\Beneficiaries\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class HouseholdMember extends Model
{
    use HasUuids;

    protected $fillable = ['organization_id', 'household_id', 'beneficiary_id', 'relationship', 'is_head', 'joined_at', 'left_at'];

    protected $casts = ['is_head' => 'boolean', 'joined_at' => 'datetime', 'left_at' => 'datetime'];

    public function household(): BelongsTo { return $this->belongsTo(Household::class); }
    public function beneficiary(): BelongsTo { return $this->belongsTo(Beneficiary::class); }
}
