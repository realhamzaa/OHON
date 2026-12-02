<?php

namespace App\Modules\Campaigns\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Entitlement extends Model
{
    use HasUuids;

    protected $fillable = ['organization_id', 'campaign_id', 'beneficiary_id', 'household_id', 'member_count', 'status', 'closed_reason', 'closed_by', 'closed_at'];

    protected $casts = ['closed_at' => 'datetime'];

    public function items(): HasMany { return $this->hasMany(EntitlementItem::class); }
}
