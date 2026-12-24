<?php

namespace App\Modules\Access\Services;

use App\Modules\Access\Models\Permission;
use App\Modules\Access\Models\Role;

/** Ready-made roles an admin can give to a new employee. */
class RoleTemplates
{
    public const ORGANIZATION_ADMIN_SLUG = 'org-admin';

    public const TEMPLATES = [
        'admin' => ['name' => 'مدير المنظمة', 'permissions' => null], // null = everything
        'supervisor' => ['name' => 'مشرف موافقات', 'permissions' => ['approvals.supervise']],
        'campaign_manager' => ['name' => 'مدير حملات', 'permissions' => ['campaigns.view', 'campaigns.manage', 'campaigns.approve', 'assignments.reassign', 'beneficiaries.view', 'lists.manage', 'reports.view']],
        'data_entry' => ['name' => 'مدخل بيانات', 'permissions' => ['beneficiaries.view', 'beneficiaries.manage', 'households.manage', 'campaigns.view', 'imports.manage', 'lists.manage']],
        'inventory_keeper' => ['name' => 'أمين مستودع', 'permissions' => ['inventory.view', 'inventory.manage']],
        // Works only inside ONE center (see the /center pages). It holds no org-wide permission on purpose.
        'center_manager' => ['name' => 'مدير مركز توزيع', 'permissions' => ['center.manage', 'distribution.deliver']],
        'distribution_clerk' => ['name' => 'موظف توزيع', 'permissions' => ['distribution.deliver']],
    ];

    public static function ensure(string $organizationId, string $key): Role
    {
        $t = self::TEMPLATES[$key];
        $role = Role::firstOrCreate(['organization_id' => $organizationId, 'slug' => $key === 'admin' ? self::ORGANIZATION_ADMIN_SLUG : $key], ['name' => $t['name']]);
        $ids = [];
        foreach ($t['permissions'] ?? PermissionCatalog::ALL as $slug) {
            $ids[] = Permission::firstOrCreate(['slug' => $slug])->id;
        }
        if ($key === 'center_manager') {
            $role->permissions()->sync($ids); // exact list, so an older version of this role loses extra permissions
        } else {
            $role->permissions()->syncWithoutDetaching($ids);
        }

        return $role;
    }
}
