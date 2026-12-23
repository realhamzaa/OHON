<?php

namespace App\Modules\Distribution\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class DistributionReceipt extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['organization_id', 'campaign_id', 'entitlement_id', 'center_id', 'recorded_by', 'recipient_name', 'recipient_national_id', 'is_proxy', 'request_key', 'public_reference'];

    protected $casts = ['is_proxy' => 'boolean', 'cancelled_at' => 'datetime'];
}
