<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Services\AccessService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Shared helpers: current organization, server-side permission checks, Arabic validation. */
abstract class AdminController extends Controller
{
    /**
     * The organization the user is working in. It comes from the session choice (/org) and is checked
     * again on every request against the user's active ORG-WIDE memberships. Without a valid choice the
     * first org-wide membership is used. Center-limited memberships never give admin access.
     */
    protected function orgId(Request $r): string
    {
        abort_unless(\App\Support\Home::isOrgWide($r->user()), 403);

        return app(\App\Modules\Core\Services\CanonicalOrganization::class)->get()->id;
    }

    protected function allow(Request $r, string $permission): string
    {
        $org = $this->orgId($r);
        abort_unless(app(AccessService::class)->can($r->user(), $org, $permission), 403);

        return $org;
    }

    /** 404 for records of another organization. */
    protected function own(Request $r, Model $m): Model
    {
        abort_unless($m->organization_id === $this->orgId($r), 404);

        return $m;
    }

    protected function ilike(): string
    {
        return \Illuminate\Support\Facades\DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
    }

    protected function validateAr(Request $r, array $rules, array $attributes = []): array
    {
        if (app()->isLocale('en')) {
            return $r->validate($rules, [], array_map([\App\Support\LocalizedText::class, 'display'], $attributes));
        }

        return $r->validate($rules, [
            'required' => 'حقل :attribute مطلوب.',
            'string' => 'قيمة :attribute غير صالحة.',
            'max' => 'حقل :attribute طويل جداً.',
            'in' => 'قيمة :attribute غير صالحة.',
            'date' => 'تاريخ :attribute غير صالح.',
            'before' => 'تاريخ :attribute غير منطقي.',
            'unique' => 'قيمة :attribute مستخدمة مسبقاً.',
            'uuid' => 'قيمة :attribute غير صالحة.',
            'exists' => 'قيمة :attribute غير صالحة.',
        ], $attributes);
    }
}
