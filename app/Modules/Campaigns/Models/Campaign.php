<?php

namespace App\Modules\Campaigns\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Campaign extends Model
{
    use HasUuids, SoftDeletes;

    protected $fillable = ['organization_id', 'name', 'code', 'status', 'owner_center_id', 'starts_on', 'ends_on', 'approved_by', 'approved_at', 'cancel_reason'];

    protected $casts = ['distribution_schedule' => 'array', 'approved_at' => 'datetime', 'starts_on' => 'date', 'ends_on' => 'date'];

    public function earlyDeliveryPolicy(): string
    {
        return $this->distribution_schedule['early_delivery'] ?? 'warn';
    }

    public const STATUSES = ['draft', 'preparing', 'approved', 'active', 'closed', 'cancelled'];

    public function items(): HasMany
    {
        return $this->hasMany(CampaignAidItem::class);
    }

    public function entitlements(): HasMany
    {
        return $this->hasMany(Entitlement::class);
    }
}
