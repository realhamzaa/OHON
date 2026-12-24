<?php

namespace App\Modules\Core\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Organization extends Model
{
    use HasUuids, SoftDeletes;

    protected $fillable = ['name', 'slug', 'logo_path', 'default_language', 'currency', 'timezone', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'is_demo' => 'boolean'];

    public function centers(): HasMany
    {
        return $this->hasMany(Center::class);
    }
}
