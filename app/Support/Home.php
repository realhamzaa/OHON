<?php

namespace App\Support;

use App\Models\User;
use App\Modules\Access\Models\Membership;

/** Where a user lands after login, and which kind of account they have. */
class Home
{
    /** The user's active membership that is tied to one center and holds center.manage (or null). */
    public static function centerMembership(User $user): ?Membership
    {
        return Membership::where('user_id', $user->id)->where('is_active', true)->whereNotNull('center_id')
            ->whereHas('role.permissions', fn ($q) => $q->where('slug', 'center.manage'))
            ->with('center')->orderBy('created_at')->first();
    }

    /** True when the user has at least one active membership that is not limited to a center. */
    public static function isOrgWide(User $user): bool
    {
        return Membership::where('user_id', $user->id)->where('is_active', true)->whereNull('center_id')->exists();
    }

    public static function url(User $user): string
    {
        return ! self::isOrgWide($user) && self::centerMembership($user) ? route('center.home') : route('pos.select');
    }
}
