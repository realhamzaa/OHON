<?php

namespace App\Modules\Distribution\Services;

use App\Models\User;
use App\Modules\Access\Services\AccessService;
use App\Modules\Campaigns\Models\Entitlement;
use App\Modules\Campaigns\Services\EntitlementService;
use App\Modules\Distribution\Models\DistributionReceipt;
use App\Modules\Documents\Services\DocumentService;
use App\Modules\Inventory\Services\InventoryService;
use App\Support\LocalizedText;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CancelDelivery
{
    public function __construct(
        private AccessService $access,
        private PreviousAssistance $previous,
        private EntitlementService $entitlements,
        private InventoryService $inventory,
        private DocumentService $documents,
    ) {}

    public function cancel(DistributionReceipt $receipt, User $actor, string $reason, bool $returnToStock): void
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages(['reason' => LocalizedText::display('أدخل سبب الإلغاء في 500 حرف أو أقل.')]);
        }

        DB::transaction(function () use ($receipt, $actor, $reason, $returnToStock) {
            $org = $receipt->organization_id;
            abort_unless($this->access->isOrganizationAdmin($actor, $org), 403);
            $types = DB::table('entitlement_deliveries as delivery')
                ->join('entitlement_items as item', 'item.id', '=', 'delivery.entitlement_item_id')
                ->where('delivery.organization_id', $org)->where('delivery.receipt_id', $receipt->id)
                ->distinct()->pluck('item.aid_type_id')->all();
            $this->previous->lockTypes($org, $types);
            $entitlement = Entitlement::where('organization_id', $org)->whereKey($receipt->entitlement_id)->lockForUpdate()->firstOrFail();
            $receipt = DistributionReceipt::where('organization_id', $org)->whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            if ($receipt->cancelled_at) {
                return;
            }

            $this->entitlements->reverseReceipt($entitlement, $receipt->id);
            $returned = $returnToStock ? $this->inventory->returnDeliveryStock($org, $receipt->id, $actor, $reason) : 0;
            $this->documents->cancelForDelivery($org, $receipt->id, $reason, $actor);
            $receipt->forceFill(['cancelled_at' => now(), 'cancelled_by' => $actor->id, 'cancel_reason' => $reason])->save();
            $this->access->audit($actor, $org, 'distribution.delivery_cancelled', 'DistributionReceipt', $receipt->id, null, [
                'reason' => $reason, 'center_id' => $receipt->center_id, 'campaign_id' => $receipt->campaign_id,
                'entitlement_id' => $entitlement->id, 'stock_return_confirmed' => $returnToStock, 'stock_movements_reversed' => $returned,
            ]);
        }, 3);
    }
}
