<?php

namespace App\Modules\Access\Services;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Audit\Models\AuditLog;

class AccessService
{
    public function isOrganizationAdmin(User $user, string $organizationId): bool
    {
        return Membership::where('user_id', $user->id)
            ->where('organization_id', $organizationId)->whereNull('center_id')->where('is_active', true)
            ->whereHas('role', fn ($role) => $role->where('organization_id', $organizationId)->where('slug', RoleTemplates::ORGANIZATION_ADMIN_SLUG))
            ->exists();
    }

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

    /** Slugs of every permission the user holds that applies inside the given center (org-wide ones included). */
    public function heldPermissions(User $user, string $organizationId, ?string $centerId): array
    {
        return \Illuminate\Support\Facades\DB::table('memberships')
            ->join('permission_role', 'permission_role.role_id', '=', 'memberships.role_id')
            ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->where('memberships.user_id', $user->id)->where('memberships.organization_id', $organizationId)->where('memberships.is_active', true)
            ->where(function ($q) use ($centerId) {
                $q->whereNull('memberships.center_id');
                if ($centerId !== null) {
                    $q->orWhere('memberships.center_id', $centerId);
                }
            })->distinct()->pluck('permissions.slug')->all();
    }

    /** A granter may only hand out a role whose permissions they all hold themselves in that center. */
    public function canGrantRole(User $granter, string $organizationId, ?string $centerId, \App\Modules\Access\Models\Role $role): bool
    {
        if ($role->organization_id !== $organizationId) {
            return false;
        }
        $held = $this->heldPermissions($granter, $organizationId, $centerId);

        return array_diff($role->permissions()->pluck('slug')->all(), $held) === [];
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
