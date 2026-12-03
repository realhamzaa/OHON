<?php

namespace App\Modules\Access\Services;

use App\Modules\Access\Models\Permission;
use App\Modules\Access\Models\Role;

/** Ready-made roles an admin can give to a new employee. */
class RoleTemplates
{
    public const TEMPLATES = [
        'admin' => ['name' => 'مدير المنظمة', 'permissions' => null], // null = everything
        'campaign_manager' => ['name' => 'مدير حملات', 'permissions' => ['campaigns.view', 'campaigns.manage', 'campaigns.approve', 'assignments.reassign', 'beneficiaries.view', 'lists.manage', 'reports.view']],
        'data_entry' => ['name' => 'مدخل بيانات', 'permissions' => ['beneficiaries.view', 'beneficiaries.manage', 'households.manage', 'campaigns.view', 'imports.manage', 'lists.manage']],
        'inventory_keeper' => ['name' => 'أمين مستودع', 'permissions' => ['inventory.view', 'inventory.manage']],
        'distribution_clerk' => ['name' => 'موظف توزيع', 'permissions' => ['distribution.deliver']],
    ];

    public static function ensure(string $organizationId, string $key): Role
    {
        $t = self::TEMPLATES[$key];
        $role = Role::firstOrCreate(['organization_id' => $organizationId, 'slug' => $key === 'admin' ? 'org-admin' : $key], ['name' => $t['name']]);
        foreach ($t['permissions'] ?? PermissionCatalog::ALL as $slug) {
            $role->permissions()->syncWithoutDetaching([Permission::firstOrCreate(['slug' => $slug])->id]);
        }

        return $role;
    }
}
