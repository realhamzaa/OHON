<?php

namespace App\Modules\Campaigns\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class AidType extends Model
{
    use HasUuids;

    protected $fillable = ['organization_id', 'name', 'code', 'unit', 'is_active', 'name_en', 'description', 'category'];

    public function displayName(): string
    {
        return app()->isLocale('en') && filled($this->name_en) ? $this->name_en : $this->name;
    }

    protected $casts = ['is_active' => 'boolean'];
}
