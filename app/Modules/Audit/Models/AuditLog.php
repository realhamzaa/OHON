<?php

namespace App\Modules\Audit\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['organization_id', 'user_id', 'action', 'subject_type', 'subject_id', 'old_values', 'new_values'];

    protected $casts = ['old_values' => 'array', 'new_values' => 'array'];

    /** The audit trail is append-only: nobody can edit or delete a row through the application. */
    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Audit logs cannot be modified.'));
        static::deleting(fn () => throw new \LogicException('Audit logs cannot be deleted.'));
    }
}
