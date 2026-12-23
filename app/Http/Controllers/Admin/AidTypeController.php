<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Access\Services\AccessService;
use App\Modules\Campaigns\Models\AidType;
use App\Modules\Core\Services\PublicReference;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AidTypeController extends AdminController
{
    public function index(Request $request, ?AidType $aidType = null)
    {
        $org = $this->allow($request, 'campaigns.manage');
        if ($aidType) {
            $this->own($request, $aidType);
        }
        $filters = $request->validate(['q' => 'nullable|string|max:150', 'status' => 'nullable|in:active,inactive']);
        $term = $filters['q'] ?? '';
        $status = $filters['status'] ?? '';
        $rows = AidType::where('organization_id', $org)
            ->when($term !== '', fn ($query) => $query->where(fn ($match) => $match
                ->where('name', $this->ilike(), "%{$term}%")->orWhere('name_en', $this->ilike(), "%{$term}%")
                ->orWhere('category', $this->ilike(), "%{$term}%")->orWhere('code', $this->ilike(), "%{$term}%")))
            ->when($status !== '', fn ($query) => $query->where('is_active', $status === 'active'))
            ->orderBy('name')->orderBy('id')->simplePaginate(25)->withQueryString();

        return view('admin.aid-types.index', compact('rows', 'aidType', 'term', 'status'));
    }

    public function save(Request $request, AccessService $audit, PublicReference $references, ?AidType $aidType = null)
    {
        $org = $this->allow($request, 'campaigns.manage');
        if ($aidType) {
            $this->own($request, $aidType);
        }
        $data = $request->validate([
            'name' => 'required|string|max:150', 'name_en' => 'nullable|string|max:150',
            'description' => 'nullable|string|max:5000', 'category' => 'nullable|string|max:120',
            'unit' => 'required|string|max:30', 'is_active' => 'required|boolean',
        ]);
        DB::transaction(function () use ($request, $audit, $references, $aidType, $org, $data) {
            if ($aidType) {
                $saved = AidType::whereKey($aidType->id)->lockForUpdate()->firstOrFail();
                $before = $saved->only(array_keys($data));
                $saved->update($data);
            } else {
                $before = null;
                $saved = AidType::create($data + ['organization_id' => $org, 'code' => $references->next($org, 'aid_type')]);
            }
            $audit->audit($request->user(), $org, $aidType ? 'aid_type.updated' : 'aid_type.created', 'AidType',
                $saved->id, $before, $saved->only(array_keys($data)));
        });

        return redirect()->route('admin.aid-types.index')->with('ok', 'تم حفظ نوع المساعدة.');
    }
}
