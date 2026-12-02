<?php

namespace App\Modules\Campaigns\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CampaignAidItem extends Model
{
    use HasUuids;

    protected $fillable = ['organization_id', 'campaign_id', 'aid_type_id', 'mode', 'base_quantity', 'per_member_quantity', 'eligibility_rules'];

    protected $casts = ['eligibility_rules' => 'array'];
}
