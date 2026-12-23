<?php

namespace App\Modules\Access\Services;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Models\Role;
use App\Modules\Core\Models\Center;
use App\Modules\Geo\Models\Area;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StaffOperations
{
    public function __construct(private AccessService $access) {}

    public function create(string $org, string $center, array $profile, array $credentials, string $roleId, User $actor): User
    {
        return DB::transaction(function () use ($org,$center,$profile,$credentials,$roleId,$actor) {
            $role=$this->role($org,$center,$roleId,$actor);
            if (User::where('email',$credentials['email'])->orWhere('national_id',$profile['national_id'])
                ->when($credentials['username'],fn ($query)=>$query->orWhere('username',$credentials['username']))->exists()) {
                throw ValidationException::withMessages(['email'=>__('توجد بيانات موظف مسجلة بالفعل.')]);
            }
            $this->assertArea($org,$profile['area_id']);
            $user=User::create(['name'=>$profile['name'],'email'=>$credentials['email'],'password'=>$credentials['password']]);
            $user->forceFill($profile + ['username'=>$credentials['username'],'must_change_password'=>true])->save();
            Membership::create(['organization_id'=>$org,'center_id'=>$center,'role_id'=>$role->id,'user_id'=>$user->id]);
            // Administrative duties are organization-wide. Keep the staff record's center assignment as a separate membership.
            if ($credentials['organization_wide'] ?? false) {
                abort_unless($this->access->can($actor,$org,'users.manage'),403);
                Membership::create(['organization_id'=>$org,'role_id'=>$role->id,'user_id'=>$user->id]);
            }
            $this->access->audit($actor,$org,'user.created','User',(string)$user->id,null,['role'=>$role->slug,'center_id'=>$center]);

            return $user;
        });
    }

    public function addExisting(string $org, string $center, int $id, string $roleId, User $actor): void
    {
        $role=$this->role($org,$center,$roleId,$actor);
        abort_unless(Membership::where('organization_id',$org)->where('user_id',$id)->exists(),404);
        if (!Membership::firstOrCreate(['organization_id'=>$org,'center_id'=>$center,'user_id'=>$id],['role_id'=>$role->id])->wasRecentlyCreated) {
            throw ValidationException::withMessages(['login'=>__('هذا الموظف مضاف إلى مركزك مسبقاً.')]);
        }
        $this->access->audit($actor,$org,'membership.added','User',(string)$id,null,['role'=>$role->slug,'center_id'=>$center]);
    }

    public function edit(string $org, string $center, int $id, array $profile, User $actor): void
    {
        $membership=$this->target($org,$center,$id,$actor,wholeAccount: true);
        $this->assertArea($org,$profile['area_id']);
        if (User::where('id','!=',$id)->where('national_id',$profile['national_id'])->exists()) {
            throw ValidationException::withMessages(['national_id'=>__('رقم الهوية مستخدم مسبقًا.')]);
        }
        $membership->user->forceFill($profile)->save();
        $this->access->audit($actor,$org,'user.profile_updated','User',(string)$id,null,['center_id'=>$center,'fields'=>array_keys($profile)]);
    }

    public function changeRole(string $org, string $center, int $id, string $roleId, User $actor): void
    {
        $membership=$this->target($org,$center,$id,$actor);
        $role=$this->role($org,$center,$roleId,$actor);
        $previous=$membership->role_id;
        $membership->update(['role_id'=>$role->id]);
        $this->access->audit($actor,$org,'membership.role_changed','User',(string)$id,['role_id'=>$previous],['role_id'=>$role->id,'center_id'=>$center]);
    }

    private function role(string $org, string $center, string $roleId, User $actor): Role
    {
        abort_unless($actor->is_active && ($this->access->can($actor,$org,'users.manage') || $this->access->can($actor,$org,'center.manage',$center)),403);
        abort_unless(Center::where('organization_id',$org)->where('is_active',true)->whereKey($center)->exists(),404);
        $role=Role::where('organization_id',$org)->findOrFail($roleId);
        abort_unless($this->access->canGrantRole($actor,$org,$center,$role),403);

        return $role;
    }

    private function target(string $org, string $center, int $id, User $actor, bool $wholeAccount = false): Membership
    {
        $membership=Membership::where('organization_id',$org)->where('center_id',$center)->where('user_id',$id)->firstOrFail();
        $this->role($org,$center,$membership->role_id,$actor);
        if (!$this->access->can($actor,$org,'users.manage')) {
            abort_if($id===$actor->id || ($wholeAccount && Membership::where('user_id',$id)->where('id','!=',$membership->id)->exists()),403);
        }

        return $membership;
    }

    private function assertArea(string $org, string $id): void
    {
        abort_unless(Area::where('organization_id',$org)->whereKey($id)->exists(),404);
        if (!app(\App\Modules\Geo\Services\AddressService::class)->path($org,$id)) {
            throw ValidationException::withMessages(['geo_path'=>__('اختر موقعًا نشطًا من التسلسل الجغرافي الصحيح.')]);
        }
    }
}
