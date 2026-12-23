<?php

namespace App\Modules\Access\Services;

use App\Models\User;
use App\Modules\Geo\Services\AddressService;
use App\Support\OperationalDate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EmployeeProfile
{
    public static function fromRequest(Request $request, string $organization, ?User $user = null): array
    {
        $request->merge(['national_id'=>\App\Modules\Beneficiaries\Services\BeneficiaryService::normalizeNationalId((string) $request->input('national_id'))]);
        $data = $request->validate([
            'name'=>'required|string|max:150',
            'national_id'=>['required','string','regex:/^[0-9]{5,30}$/D',Rule::unique('users','national_id')->ignore($user?->id)],
            'mobile'=>['required','string','max:30','regex:/^\+?[0-9][0-9 ().-]{5,28}[0-9]$/D'],
            'date_of_birth'=>['required','date_format:Y-m-d','before:'.OperationalDate::today()],
            'gender'=>'required|in:male,female','geo_path'=>'required|array|max:50','geo_path.*'=>'nullable|uuid',
            'address_line'=>'required|string|max:500',
            'photo'=>['nullable','file','image','mimes:jpg,jpeg,png,webp','max:2048','dimensions:max_width=4096,max_height=4096'],
        ]);
        $area=app(AddressService::class)->resolvePath($organization,$data['geo_path']);
        if (!$area) {
            throw ValidationException::withMessages(['geo_path'=>__('اختر موقع العنوان.')]);
        }
        if ($request->hasFile('photo')) {
            $path = $request->file('photo')->store('employee-photos/'.$organization, 'local');
            if (!$path) {
                throw ValidationException::withMessages(['photo'=>__('تعذر حفظ صورة الموظف.')]);
            }
            $data['photo_path'] = $path;
        }
        unset($data['geo_path'], $data['photo']);

        return $data + ['area_id'=>$area->id];
    }

    public static function photo(User $user, string $organization)
    {
        $path = $user->photo_path;
        abort_unless($path && str_starts_with($path, 'employee-photos/'.$organization.'/') && Storage::disk('local')->exists($path),404);

        return Storage::disk('local')->response($path, null, ['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
}
