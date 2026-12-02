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
    /** Organization of the user's first active membership. */
    protected function orgId(Request $r): string
    {
        $m = Membership::where('user_id', $r->user()->id)->where('is_active', true)->orderBy('created_at')->first();
        abort_unless($m, 403);

        return $m->organization_id;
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
