<?php

namespace App\Modules\Beneficiaries\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class HouseholdResident extends Model
{
    use HasUuids;

    protected $fillable = ['organization_id','household_id','national_id','name','name_ar','name_en','relationship','phone',
        'date_of_birth','gender','linked_beneficiary_id','parent_beneficiary_id','left_at'];

    protected $casts = ['date_of_birth'=>'date','left_at'=>'datetime'];

    public function displayName(): string
    {
        return app()->isLocale('en')
            ? ($this->name_en ?? $this->name_ar ?? $this->name)
            : ($this->name_ar ?? $this->name_en ?? $this->name);
    }
}
