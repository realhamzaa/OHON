<?php

namespace App\Modules\Access\Services;

class PermissionCatalog
{
    public const ALL = [
        'campaigns.approve', 'campaigns.cancel',
        'entitlements.close',
        'assignments.reassign', 'assignments.reassign_after_approval',
        'distribution.deliver',
        'users.manage',
        'beneficiaries.view', 'beneficiaries.manage', 'households.manage', 'geo.manage',
        'campaigns.view', 'campaigns.manage',
        'inventory.view', 'inventory.manage', 'approvals.decide', 'approvals.self_approve', 'imports.manage', 'lists.manage', 'reports.view',
    ];
}
