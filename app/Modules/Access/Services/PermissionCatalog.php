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
    ];
}
