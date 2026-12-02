<?php

namespace App\Modules\Campaigns\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class AidType extends Model
{
    use HasUuids;

    protected $fillable = ['organization_id', 'name', 'code', 'unit', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
