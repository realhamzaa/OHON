<?php

namespace App\Support;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Core\Services\CanonicalOrganization;

/** Where a user lands after login, which kind of account they have, and which center/org they are working in. */
class Home
{
    /** All active center-limited memberships that hold center.manage (one per center the user manages). */
    public static function centerMemberships(User $user)
    {
        return self::memberships($user)->whereNotNull('center_id')
            ->whereHas('role.permissions', fn ($q) => $q->where('slug', 'center.manage'))
            ->with('center')->orderBy('created_at')->get();
    }

    /** The center the user is working in now: the one chosen in the session if still valid, else the first. */
    public static function centerMembership(User $user): ?Membership
    {
        $all = self::centerMemberships($user);
        $chosen = session('current_center_membership_id');
        $pick = $chosen ? $all->firstWhere('id', $chosen) : null;

        return $pick ?? $all->first();
    }

    /** Active org-wide memberships (not limited to a center). */
    public static function orgWideMemberships(User $user)
    {
        return self::memberships($user)->whereNull('center_id')->with('organization')->orderBy('created_at')->get();
    }

    /** True when the user has at least one active membership that is not limited to a center. */
    public static function isOrgWide(User $user): bool
    {
        return self::memberships($user)->whereNull('center_id')->exists();
    }

    private static function memberships(User $user)
    {
        return Membership::where('user_id', $user->id)->where('is_active', true)
            ->where('organization_id', app(CanonicalOrganization::class)->get()?->id);
    }

    public static function url(User $user): string
    {
        return ! self::isOrgWide($user) && self::centerMembership($user) ? route('center.home') : route('pos.select');
    }
}
