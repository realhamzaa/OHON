<?php

namespace App\Modules\Imports\Services;

use App\Models\User;
use App\Modules\Access\Services\AccessService;
use App\Modules\Approvals\Services\ApprovalService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Saved beneficiary lists. An approved version never changes: editing makes a new version. */
class SavedListService
{
    public function __construct(private AccessService $access = new AccessService()) {}

    private function fail(string $f, string $m): never
    {
        throw ValidationException::withMessages([$f => $m]);
    }

    public function create(string $org, string $name, ?string $source, ?User $actor): string
    {
        if (trim($name) === '') {
            $this->fail('name', 'اسم القائمة مطلوب.');
        }
        $id = (string) Str::uuid();
        DB::table('saved_lists')->insert(['id' => $id, 'organization_id' => $org, 'name' => $name, 'source' => $source, 'created_by' => $actor?->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->access->audit($actor, $org, 'list.created', 'SavedList', $id, null, ['name' => $name]);

        return $id;
    }

    /** New draft version (next number). $beneficiaryIds are checked to belong to the organization. */
    public function addVersion(string $org, string $listId, array $beneficiaryIds, ?User $actor, ?string $fileName = null, ?string $filePath = null): string
    {
        $list = DB::table('saved_lists')->where('id', $listId)->where('organization_id', $org)->first();
        $list || $this->fail('list', 'القائمة غير موجودة.');

        return DB::transaction(function () use ($org, $listId, $beneficiaryIds, $actor, $fileName, $filePath) {
            $no = (int) DB::table('saved_list_versions')->where('saved_list_id', $listId)->max('version_no') + 1;
            $vid = (string) Str::uuid();
            DB::table('saved_list_versions')->insert(['id' => $vid, 'organization_id' => $org, 'saved_list_id' => $listId, 'version_no' => $no,
                'original_file_name' => $fileName, 'original_file_path' => $filePath, 'created_by' => $actor?->id, 'created_at' => now(), 'updated_at' => now()]);
            $valid = DB::table('beneficiaries')->where('organization_id', $org)->whereIn('id', array_values(array_unique($beneficiaryIds)))->pluck('id');
            foreach ($valid as $bid) {
                DB::table('saved_list_members')->insert(['version_id' => $vid, 'beneficiary_id' => $bid]);
            }

            return $vid;
        });
    }

    /** "Edit" an approved (or any) version = copy it to a new draft. */
    public function newVersionFrom(string $org, string $versionId, ?User $actor): string
    {
        $v = DB::table('saved_list_versions')->where('id', $versionId)->where('organization_id', $org)->first();
        $v || $this->fail('version', 'النسخة غير موجودة.');
        $ids = DB::table('saved_list_members')->where('version_id', $versionId)->pluck('beneficiary_id')->all();

        return $this->addVersion($org, $v->saved_list_id, $ids, $actor);
    }

    private function draft(string $org, string $versionId): object
    {
        $v = DB::table('saved_list_versions')->where('id', $versionId)->where('organization_id', $org)->first();
        $v || $this->fail('version', 'النسخة غير موجودة.');
        if ($v->status !== 'draft') {
            $this->fail('version', 'النسخة المعتمدة أو قيد الاعتماد لا تتغير. أنشئ نسخة جديدة.');
        }

        return $v;
    }

    public function addMember(string $org, string $versionId, string $beneficiaryId): void
    {
        $this->draft($org, $versionId);
        if (! DB::table('beneficiaries')->where('id', $beneficiaryId)->where('organization_id', $org)->exists()) {
            $this->fail('beneficiary', 'المستفيد غير موجود.');
        }
        if (! DB::table('saved_list_members')->where('version_id', $versionId)->where('beneficiary_id', $beneficiaryId)->exists()) {
            DB::table('saved_list_members')->insert(['version_id' => $versionId, 'beneficiary_id' => $beneficiaryId]);
        }
    }

    public function removeMember(string $org, string $versionId, string $beneficiaryId): void
    {
        $this->draft($org, $versionId);
        DB::table('saved_list_members')->where('version_id', $versionId)->where('beneficiary_id', $beneficiaryId)->delete();
    }

    /** Ask for approval through the approval workflow. */
    public function submit(string $org, string $versionId, ?User $actor): string
    {
        $v = $this->draft($org, $versionId);
        if (! DB::table('saved_list_members')->where('version_id', $versionId)->exists()) {
            $this->fail('version', 'القائمة فارغة.');
        }

        return DB::transaction(function () use ($org, $v, $actor) {
            DB::table('saved_list_versions')->where('id', $v->id)->update(['status' => 'pending', 'updated_at' => now()]);

            return app(ApprovalService::class)->request($org, 'list_approval', ['version_id' => $v->id], 'اعتماد النسخة ' . $v->version_no, $actor, 'SavedListVersion', $v->id);
        });
    }

    /** Called by the approval workflow. */
    public function markApproved(string $org, string $versionId, ?User $actor): void
    {
        DB::table('saved_list_versions')->where('id', $versionId)->where('organization_id', $org)->where('status', 'pending')
            ->update(['status' => 'approved', 'approved_at' => now(), 'updated_at' => now()]);
        $this->access->audit($actor, $org, 'list.version_approved', 'SavedListVersion', $versionId);
    }

    /** @return array{added: array, removed: array, same: int} beneficiary ids */
    public function compare(string $org, string $a, string $b): array
    {
        foreach ([$a, $b] as $v) {
            DB::table('saved_list_versions')->where('id', $v)->where('organization_id', $org)->exists() || $this->fail('version', 'النسخة غير موجودة.');
        }
        $x = DB::table('saved_list_members')->where('version_id', $a)->pluck('beneficiary_id')->all();
        $y = DB::table('saved_list_members')->where('version_id', $b)->pluck('beneficiary_id')->all();

        return ['added' => array_values(array_diff($y, $x)), 'removed' => array_values(array_diff($x, $y)), 'same' => count(array_intersect($x, $y))];
    }
}
