<?php

namespace App\Modules\Notifications\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class NotificationService
{
    /** Notify every active member of the organization whose role holds the permission. */
    public function toPermission(string $orgId, string $permission, string $type, string $title, ?string $body = null, ?string $url = null, bool $dedupeToday = false): int
    {
        $userIds = DB::table('memberships')
            ->join('permission_role', 'permission_role.role_id', '=', 'memberships.role_id')
            ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->where('memberships.organization_id', $orgId)->where('memberships.is_active', true)
            ->where('permissions.slug', $permission)
            ->distinct()->pluck('memberships.user_id');

        $n = 0;
        foreach ($userIds as $uid) {
            if ($dedupeToday && DB::table('ohon_notifications')->where('user_id', $uid)->where('type', $type)->where('title', $title)
                ->where('created_at', '>=', now()->startOfDay())->exists()) {
                continue;
            }
            $this->toUser($orgId, (int) $uid, $type, $title, $body, $url);
            $n++;
        }

        return $n;
    }

    public function toUser(string $orgId, int $userId, string $type, string $title, ?string $body = null, ?string $url = null): void
    {
        DB::table('ohon_notifications')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $orgId, 'user_id' => $userId, 'type' => $type,
            'title' => $title, 'body' => $body, 'url' => $url, 'created_at' => now(),
        ]);
    }
}
