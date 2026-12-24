<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Access\Services\AccessService;
use App\Modules\Core\Services\CanonicalOrganization;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;

class OrgController extends AdminController
{
    public function show(Request $request, CanonicalOrganization $canonical, AccessService $access)
    {
        $organization = $canonical->get();
        abort_unless($access->isOrganizationAdmin($request->user(), $organization->id), 403);

        return view('admin.org', compact('organization'));
    }

    public function update(Request $request, CanonicalOrganization $canonical, AccessService $access)
    {
        $organization = $canonical->get();
        abort_unless($access->isOrganizationAdmin($request->user(), $organization->id), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'], 'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:60'], 'information' => ['nullable', 'string', 'max:5000'],
            'reference_prefixes' => ['sometimes', 'array:'.implode(',', array_keys(\App\Modules\Core\Services\PublicReference::KINDS))],
            'reference_prefixes.*' => ['nullable', 'regex:/^[A-Z][A-Z0-9]{0,9}$/'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:max_width=2048,max_height=2048'],
        ]);
        $attributes = Arr::except($data, ['logo', 'reference_prefixes']);
        if (isset($data['reference_prefixes'])) {
            $prefixes = array_filter($data['reference_prefixes']);
            $effective = $prefixes + array_map(fn ($kind) => $kind[0], \App\Modules\Core\Services\PublicReference::KINDS);
            if (count(array_unique($effective)) !== count($effective)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['reference_prefixes' => __('استخدم بادئة مختلفة لكل نوع من الرموز.')]);
            }
            $attributes['reference_prefixes'] = json_encode($prefixes, JSON_THROW_ON_ERROR);
        }
        if ($request->hasFile('logo')) {
            $attributes['logo_path'] = $request->file('logo')->store('organization-logos/'.$organization->id, 'local');
        }
        $organization->forceFill($attributes)->save();
        $access->audit($request->user(), $organization->id, 'organization.profile_updated', 'Organization', $organization->id, null, ['fields' => array_keys($attributes)]);

        return back()->with('ok', 'تم حفظ إعدادات المنظمة.');
    }

    public function logo(Request $request, CanonicalOrganization $canonical)
    {
        $organization = $canonical->get();
        abort_unless($organization?->logo_path && str_starts_with($organization->logo_path, 'organization-logos/'.$organization->id.'/'), 404);
        abort_unless(Storage::disk('local')->exists($organization->logo_path), 404);

        return Storage::disk('local')->response($organization->logo_path, headers: ['Cache-Control' => 'private, max-age=300']);
    }
}
