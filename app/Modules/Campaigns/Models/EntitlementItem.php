<?php

namespace App\Modules\Campaigns\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class EntitlementItem extends Model
{
    use HasUuids;

    protected $fillable = ['organization_id', 'entitlement_id', 'aid_type_id', 'eligibility_snapshot', 'entitled_quantity', 'delivered_quantity'];

    protected $casts = ['entitled_quantity' => 'decimal:2', 'delivered_quantity' => 'decimal:2'];

    public function remaining(): string
    {
        return number_format((float) $this->entitled_quantity - (float) $this->delivered_quantity, 2, '.', '');
    }
}
