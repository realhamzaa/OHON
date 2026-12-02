<?php

namespace App\Modules\Beneficiaries\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class BeneficiaryHistory extends Model
{
    use HasUuids;

    protected $fillable = ['organization_id', 'beneficiary_id', 'changed_by', 'old_values'];

    protected $casts = ['old_values' => 'array'];

    public const UPDATED_AT = null;
}
