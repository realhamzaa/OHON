<?php

namespace App\Modules\Access\Services;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Audit\Models\AuditLog;

class AccessService
{
    /** True if the user holds the permission in the organization (and center, when given). */
    public function can(User $user, string $organizationId, string $permissionSlug, ?string $centerId = null): bool
    {
        return Membership::query()
            ->where('user_id', $user->id)
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->where(function ($q) use ($centerId) {
                $q->whereNull('center_id');
                if ($centerId !== null) {
                    $q->orWhere('center_id', $centerId);
                }
            })
            ->whereHas('role.permissions', fn ($q) => $q->where('slug', $permissionSlug))
            ->exists();
    }

    public function audit(?User $user, ?string $organizationId, string $action, string $subjectType, ?string $subjectId, ?array $old = null, ?array $new = null): AuditLog
    {
        return AuditLog::create([
            'organization_id' => $organizationId,
            'user_id' => $user?->id,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'old_values' => $old,
            'new_values' => $new,
        ]);
    }
}
