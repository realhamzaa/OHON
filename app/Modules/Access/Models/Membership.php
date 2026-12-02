<?php

namespace App\Modules\Access\Models;

use App\Models\User;
use App\Modules\Core\Models\Center;
use App\Modules\Core\Models\Organization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A user's role in an organization, optionally limited to one center. */
class Membership extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'organization_id', 'center_id', 'role_id', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function organization(): BelongsTo { return $this->belongsTo(Organization::class); }
    public function center(): BelongsTo { return $this->belongsTo(Center::class); }
    public function role(): BelongsTo { return $this->belongsTo(Role::class); }
}
