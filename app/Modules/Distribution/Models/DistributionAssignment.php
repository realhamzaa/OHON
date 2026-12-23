<?php

namespace App\Modules\Distribution\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class DistributionAssignment extends Model
{
    use HasUuids;

    protected $fillable = ['organization_id', 'campaign_id', 'entitlement_id', 'center_id', 'source', 'scheduled_on'];

    protected $casts = ['scheduled_on' => 'date'];
}
