<?php

namespace App\View;

use App\Models\User;
use App\Modules\Core\Models\Organization;
use App\Support\Home;
use App\Support\Nav;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Supplies the application shell (sidebar, breadcrumbs, org and center selectors, notification count). */
class ShellComposer
{
    public function compose(View $view): void
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            $view->with('shell', null);

            return;
        }
        $orgId = Nav::currentOrgId($user);
        $kind = Nav::kind($user);
        $view->with('shell', [
            'kind' => $kind,
            'home' => Nav::home($user),
            'groups' => Nav::groups($user),
            'crumbs' => Nav::crumbs($user, request()->route()?->getName()),
            'orgName' => $orgId ? Organization::whereKey($orgId)->value('name') : null,
            'centers' => $kind === 'center' ? Home::centerMemberships($user) : collect(),
            'currentCenter' => $kind === 'center' ? Home::centerMembership($user) : null,
            'unread' => DB::table('ohon_notifications')->where('organization_id', $orgId)->where('user_id', $user->id)->whereNull('read_at')->count(),
            'notificationsUrl' => $kind === 'admin' ? route('admin.notifications') : null,
        ]);
    }
}
