<?php

namespace App\Modules\Imports\Services;

use App\Support\Labels;
use Illuminate\Support\Facades\DB;

class CenterExportData
{
    public function entitlements(string $organization, string $center, string $term = '')
    {
        $query = DB::table('distribution_assignments as a')
            ->join('entitlements as e', 'e.id', '=', 'a.entitlement_id')
            ->join('campaigns as c', 'c.id', '=', 'a.campaign_id')
            ->leftJoin('beneficiaries as b', 'b.id', '=', 'e.beneficiary_id')
            ->leftJoin('household_members as hm', function ($j) {
                $j->on('hm.household_id', '=', 'e.household_id')->where('hm.is_head', true)->whereNull('hm.left_at');
            })
            ->leftJoin('beneficiaries as hb', 'hb.id', '=', 'hm.beneficiary_id')
            ->where('a.center_id', $center)->where('a.organization_id', $organization)
            ->selectRaw('e.id as eid, c.name as campaign, e.status as status, coalesce(b.full_name, hb.full_name) as name, coalesce(b.national_id, hb.national_id) as nid')
            ->selectRaw('coalesce(b.full_name_ar, hb.full_name_ar) as full_name_ar, coalesce(b.full_name_en, hb.full_name_en) as full_name_en')
            ->addSelect('a.id as assignment_id', 'a.scheduled_on');
        if ($term !== '') {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';
            $query->where(fn ($where) => $where->whereRaw("lower(coalesce(b.full_name, hb.full_name)) like ? escape '!'", [$like])
                ->orWhereRaw("lower(coalesce(b.full_name_ar, hb.full_name_ar)) like ? escape '!'", [$like])
                ->orWhereRaw("lower(coalesce(b.full_name_en, hb.full_name_en)) like ? escape '!'", [$like])
                ->orWhereRaw("lower(coalesce(b.national_id, hb.national_id)) like ? escape '!'", [$like]));
        }

        return $query;
    }

    public function dataset(string $organization, string $scope, array $filters): array
    {
        if ($scope === 'center-beneficiaries') {
            $rows = $this->entitlements($organization, $filters['center_id'], $filters['q'] ?? '')
                ->orderBy('c.name')->orderByRaw('coalesce(b.full_name, hb.full_name)')->orderBy('a.id')->lazy(500)
                ->map(fn ($row) => [$row->name, $row->nid, $row->campaign, Labels::get(Labels::ENTITLEMENT, $row->status), $row->full_name_ar, $row->full_name_en, $row->scheduled_on]);

            return [$scope, ['الاسم', 'رقم الهوية', 'الحملة', 'الحالة', 'full_name_ar', 'full_name_en', 'scheduled_on'], $rows];
        }

        $rows = DB::table('distribution_receipts as r')->join('campaigns as c', 'c.id', '=', 'r.campaign_id')->leftJoin('users as u', 'u.id', '=', 'r.recorded_by')
            ->where('r.center_id', $filters['center_id'])->where('r.organization_id', $organization)
            ->select(['r.created_at', 'c.name as campaign', 'r.recipient_name', 'r.recipient_national_id', 'r.is_proxy', 'u.name as clerk', 'r.cancelled_at'])
            ->orderByDesc('r.created_at')->orderBy('r.id')->lazy(500)
            ->map(fn ($x) => [$x->created_at, $x->campaign, $x->recipient_name, $x->recipient_national_id, $x->is_proxy ? 'نعم' : 'لا', $x->clerk, $x->cancelled_at]);

        return [$scope, ['التاريخ', 'الحملة', 'المستلم', 'هوية المستلم', 'بالوكالة', 'الموظف', 'وقت إلغاء التسليم'], $rows];
    }
}
