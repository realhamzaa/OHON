<?php

namespace App\Modules\Distribution\Services;

use App\Modules\Campaigns\Models\Entitlement;
use Illuminate\Support\Facades\DB;

class PreviousAssistance
{
    /** Latest effective delivery and total delivery count for each matching aid type. */
    public function forEntitlement(Entitlement $entitlement, array $aidTypeIds): array
    {
        if ($aidTypeIds === []) {
            return [];
        }

        $org = $entitlement->organization_id;
        $source = new AssistanceHistory;
        $deliveries = $entitlement->beneficiary_id
            ? $source->forPerson($org, $entitlement->beneficiary_id)
            : $source->forHousehold($org, $entitlement->household_id);
        $history = $deliveries
            ->join('aid_types as aid', 'aid.id', '=', 'item.aid_type_id')
            ->join('campaigns as campaign', 'campaign.id', '=', 'e.campaign_id')
            ->whereIn('item.aid_type_id', $aidTypeIds)
            ->select('d.id', 'item.aid_type_id', 'aid.name as aid_name', 'aid.unit', 'campaign.name as campaign', 'd.created_at', 'd.quantity')
            ->selectRaw('count(*) over (partition by item.aid_type_id) as delivery_count')
            ->selectRaw('row_number() over (partition by item.aid_type_id order by d.created_at desc, d.id desc) as position');

        return DB::query()->fromSub($history, 'history')->where('position', 1)->orderBy('aid_name')->get()->map(fn ($row) => [
            'aid_type_id' => $row->aid_type_id,
            'aid_name' => $row->aid_name,
            'campaign' => $row->campaign,
            'date' => substr((string) $row->created_at, 0, 16),
            'quantity' => (string) $row->quantity,
            'unit' => $row->unit,
            'count' => (int) $row->delivery_count,
            'version' => hash('sha256', $row->id.':'.$row->delivery_count),
        ])->all();
    }

    /** Serialize checks and writes for the same aid type, including across campaigns. */
    public function lockTypes(string $organizationId, array $aidTypeIds): void
    {
        DB::table('aid_types')->where('organization_id', $organizationId)
            ->whereIn('id', $aidTypeIds)->orderBy('id')->lockForUpdate()->get(['id']);
    }
}
