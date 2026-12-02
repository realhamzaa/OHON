<?php

namespace App\Modules\Campaigns\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class EntitlementDelivery extends Model
{
    use HasUuids;

    protected $fillable = ['organization_id', 'entitlement_id', 'entitlement_item_id', 'quantity', 'recorded_by', 'center_id', 'receipt_id'];

    protected $casts = ['quantity' => 'decimal:2'];

    public const UPDATED_AT = null;
}
