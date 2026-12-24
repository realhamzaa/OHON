<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Imports\Services\SavedListService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ListController extends AdminController
{
    public function __construct(private SavedListService $svc) {}

    public function index(Request $r)
    {
        $org = $this->allow($r, 'lists.manage');
        $lists = DB::table('saved_lists')->where('organization_id', $org)->orderByDesc('created_at')->get();
        $versions = DB::table('saved_list_versions')->whereIn('saved_list_id', $lists->pluck('id'))->orderByDesc('version_no')->get()->groupBy('saved_list_id');

        return view('admin.lists.index', ['lists' => $lists, 'versions' => $versions]);
    }

    public function store(Request $r)
    {
        $org = $this->allow($r, 'lists.manage');
        $d = $this->validateAr($r, ['name' => 'required|string|max:200', 'source' => 'nullable|string|max:100'], ['name' => 'الاسم']);
        $this->svc->create($org, $d['name'], $d['source'] ?? null, $r->user());

        return back()->with('ok', 'تم إنشاء القائمة. استورد ملفاً من شاشة الاستيراد لإضافة نسخة.');
    }

    public function show(Request $r, string $version)
    {
        $org = $this->allow($r, 'lists.manage');
        $v = DB::table('saved_list_versions')->where('id', $version)->where('organization_id', $org)->first();
        abort_unless($v, 404);
        $members = DB::table('saved_list_members')->join('beneficiaries', 'beneficiaries.id', '=', 'saved_list_members.beneficiary_id')->where('version_id', $v->id)
            ->orderBy('beneficiaries.full_name')->get(['beneficiaries.id', 'beneficiaries.full_name', 'beneficiaries.national_id']);
        $compare = null;
        if ($other = $r->query('with')) {
            $c = $this->svc->compare($org, $other, $v->id);
            $names = fn ($ids) => DB::table('beneficiaries')->whereIn('id', $ids)->get(['full_name', 'national_id']);
            $compare = ['added' => $names($c['added']), 'removed' => $names($c['removed']), 'same' => $c['same']];
        }

        return view('admin.lists.show', [
            'canDoc' => app(\App\Modules\Access\Services\AccessService::class)->can($r->user(), $org, 'documents.manage'), 'v' => $v, 'list' => DB::table('saved_lists')->where('id', $v->saved_list_id)->first(), 'members' => $members,
            'others' => DB::table('saved_list_versions')->where('saved_list_id', $v->saved_list_id)->where('id', '!=', $v->id)->orderBy('version_no')->get(), 'compare' => $compare,
        ]);
    }

    public function newVersion(Request $r, string $version)
    {
        $org = $this->allow($r, 'lists.manage');
        $id = $this->svc->newVersionFrom($org, $version, $r->user());

        return redirect()->route('admin.lists.show', $id)->with('ok', 'تم إنشاء نسخة جديدة قابلة للتعديل.');
    }

    public function addMember(Request $r, string $version)
    {
        $org = $this->allow($r, 'lists.manage');
        $d = $this->validateAr($r, ['national_id' => 'required|string|max:40'], ['national_id' => 'رقم الهوية']);
        $b = DB::table('beneficiaries')->where('organization_id', $org)->whereNull('deleted_at')->where('national_id', preg_replace('/\s+/', '', trim($d['national_id'])))->first();
        if (! $b) {
            return back()->withErrors(['national_id' => 'لا يوجد مستفيد بهذا الرقم.']);
        }
        $this->svc->addMember($org, $version, $b->id);

        return back()->with('ok', 'تمت الإضافة.');
    }

    public function removeMember(Request $r, string $version, string $beneficiary)
    {
        $org = $this->allow($r, 'lists.manage');
        $this->svc->removeMember($org, $version, $beneficiary);

        return back()->with('ok', 'تمت الإزالة.');
    }

    public function submit(Request $r, string $version)
    {
        $org = $this->allow($r, 'lists.manage');
        $this->svc->submit($org, $version, $r->user());

        return back()->with('ok', 'أُرسلت النسخة للموافقة.');
    }
}
