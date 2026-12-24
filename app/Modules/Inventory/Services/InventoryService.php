<?php

namespace App\Modules\Inventory\Services;

use App\Models\User;
use App\Modules\Access\Services\AccessService;
use App\Modules\Approvals\Services\ApprovalService;
use App\Modules\Notifications\Services\NotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stock with batches. Quantities are compared in cents (2 decimals), stock can never go negative,
 * issues take the earliest-expiring valid batch first (FEFO).
 */
class InventoryService
{
    public function __construct(private AccessService $access = new AccessService()) {}

    public static function c(float|string|null $v): int
    {
        return (int) round(((float) $v) * 100);
    }

    public static function d(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    private function fail(string $field, string $msg): never
    {
        throw ValidationException::withMessages([$field => $msg]);
    }

    private function warehouse(string $org, string $id): object
    {
        $w = DB::table('warehouses')->where('id', $id)->where('organization_id', $org)->first();
        $w || $this->fail('warehouse_id', 'المستودع غير موجود.');

        return $w;
    }

    private function item(string $org, string $id): object
    {
        $i = DB::table('stock_items')->where('id', $id)->where('organization_id', $org)->first();
        $i || $this->fail('stock_item_id', 'الصنف غير موجود.');

        return $i;
    }

    public function createWarehouse(string $org, string $name, ?string $code = null, ?string $centerId = null): string
    {
        return DB::transaction(function () use ($org, $name, $code, $centerId) {
            $code ??= app(\App\Modules\Core\Services\PublicReference::class)->next($org, 'warehouse');
            if (DB::table('warehouses')->where('organization_id', $org)->where('code', $code)->exists()) {
                $this->fail('code', 'رمز المستودع مستخدم مسبقاً.');
            }
            if ($centerId && ! DB::table('centers')->where('id', $centerId)->where('organization_id', $org)->exists()) {
                $this->fail('center_id', 'المركز غير موجود.');
            }
            $id = (string) Str::uuid();
            DB::table('warehouses')->insert(['id' => $id, 'organization_id' => $org, 'center_id' => $centerId, 'name' => $name, 'code' => $code, 'created_at' => now(), 'updated_at' => now()]);

            return $id;
        });
    }

    public function createItem(string $org, string $name, ?string $code = null, string $unit = 'unit', float $threshold = 0, ?string $aidTypeId = null, array $catalog = []): string
    {
        return DB::transaction(function () use ($org, $name, $code, $unit, $threshold, $aidTypeId, $catalog) {
            $code ??= app(\App\Modules\Core\Services\PublicReference::class)->next($org, 'item');
            if (DB::table('stock_items')->where('organization_id', $org)->where('code', $code)->exists()) {
                $this->fail('code', 'رمز الصنف مستخدم مسبقاً.');
            }
            if ($aidTypeId && ! DB::table('aid_types')->where('id', $aidTypeId)->where('organization_id', $org)->where('is_active', true)->exists()) {
                $this->fail('aid_type_id', 'نوع المساعدة غير موجود.');
            }
            $id = (string) Str::uuid();
            DB::table('stock_items')->insert(['id' => $id, 'organization_id' => $org, 'aid_type_id' => $aidTypeId, 'name' => $name, 'code' => $code,
                'unit' => $unit, 'low_stock_threshold' => $threshold, 'created_at' => now(), 'updated_at' => now()] + $catalog);

            return $id;
        });
    }

    public function updateCatalogItem(string $org,string $id,array $attributes): void
    {
        $this->item($org,$id);
        DB::table('stock_items')->where('organization_id',$org)->where('id',$id)->update($attributes+['updated_at'=>now()]);
    }

    /** Warehouses the user may work with: those assigned to them, or all when none are assigned. */
    public function accessibleWarehouseIds(string $org, User $u): array
    {
        // Fail closed: only an explicit org-wide permission sees every warehouse. Anyone else sees assigned ones only.
        if ($this->access->can($u, $org, 'inventory.all_warehouses')) {
            return DB::table('warehouses')->where('organization_id', $org)->pluck('id')->all();
        }
        $assigned = DB::table('warehouse_users')->join('warehouses', 'warehouses.id', '=', 'warehouse_users.warehouse_id')
            ->where('warehouse_users.user_id', $u->id)->where('warehouses.organization_id', $org)->pluck('warehouses.id')->all();

        return $assigned;
    }

    public function assertBatchAccess(string $org, User $u, string $batchId): void
    {
        $wh = DB::table('stock_batches')->where('id', $batchId)->where('organization_id', $org)->value('warehouse_id');
        abort_unless($wh, 404);
        $this->assertWarehouseAccess($org, $u, $wh);
    }

    public function assertReservationAccess(string $org, User $u, string $reservationId): void
    {
        $wh = DB::table('stock_reservations')->where('id', $reservationId)->where('organization_id', $org)->value('warehouse_id');
        abort_unless($wh, 404);
        $this->assertWarehouseAccess($org, $u, $wh);
    }

    public function assertWarehouseAccess(string $org, User $u, string $warehouseId): void
    {
        if (! in_array($warehouseId, $this->accessibleWarehouseIds($org, $u), true)) {
            abort(403);
        }
    }

    private function movement(string $org, string $wh, string $item, string $batch, string $type, int $cents, ?string $reason, ?User $actor, ?string $refType = null, ?string $refId = null, ?string $receivedOn = null): void
    {
        DB::table('stock_movements')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $org, 'warehouse_id' => $wh, 'stock_item_id' => $item, 'batch_id' => $batch,
            'type' => $type, 'quantity' => self::d($cents), 'reason' => $reason, 'reference_type' => $refType, 'reference_id' => $refId,
            'user_id' => $actor?->id, 'created_at' => now(), 'received_on' => $receivedOn,
            'public_reference' => app(\App\Modules\Core\Services\PublicReference::class)->independent($org, 'movement'),
        ]);
    }

    /** Add stock to a batch (creates it when new). */
    public function receive(string $org, string $warehouseId, string $itemId, float $qty, ?string $batchNo, ?string $expiresOn, ?User $actor, ?string $reason = null, string $type = 'receipt', ?string $producedOn = null, ?string $receivedOn = null, ?string $supplierLot = null): string
    {
        if (self::c($qty) <= 0) {
            $this->fail('quantity', 'الكمية يجب أن تكون أكبر من صفر.');
        }
        $this->warehouse($org, $warehouseId);
        $this->item($org, $itemId);
        $batchNo = trim((string) $batchNo) ?: null;
        $expiresOn = $expiresOn ?: null;

        return DB::transaction(function () use ($org, $warehouseId, $itemId, $qty, $batchNo, $expiresOn, $actor, $reason, $type, $producedOn, $receivedOn, $supplierLot) {
            $batchNo ??= app(\App\Modules\Core\Services\PublicReference::class)->next($org, 'batch');
            $b = DB::table('stock_batches')->where('warehouse_id', $warehouseId)->where('stock_item_id', $itemId)->where('batch_no', $batchNo)->lockForUpdate()->first();
            if ($b) {
                $sameExpiry = ($b->expires_on ? substr((string) $b->expires_on, 0, 10) : null) === $expiresOn;
                if (! $sameExpiry) {
                    $this->fail('expires_on', 'رقم الدفعة موجود بتاريخ انتهاء مختلف. استخدم رقم دفعة جديداً.');
                }
                if ($producedOn && $b->produced_on && (string) $b->produced_on !== $producedOn) {
                    $this->fail('produced_on', 'تاريخ الإنتاج يختلف عن تاريخ الدفعة المحفوظ.');
                }
                if ($b->status !== 'ok') {
                    $this->fail('batch_no', 'هذه الدفعة تالفة أو منتهية. استخدم رقم دفعة جديداً.');
                }
                DB::table('stock_batches')->where('id', $b->id)->update(['quantity' => self::d(self::c($b->quantity) + self::c($qty)), 'updated_at' => now()]);
                $id = $b->id;
            } else {
                $id = (string) Str::uuid();
                DB::table('stock_batches')->insert(['id' => $id, 'organization_id' => $org, 'warehouse_id' => $warehouseId, 'stock_item_id' => $itemId,
                    'batch_no' => $batchNo, 'supplier_lot' => $supplierLot, 'expires_on' => $expiresOn, 'produced_on' => $producedOn, 'received_on' => $receivedOn ?? \App\Support\OperationalDate::today(), 'quantity' => self::d(self::c($qty)), 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->movement($org, $warehouseId, $itemId, $id, $type, self::c($qty), $reason, $actor, receivedOn: $type === 'receipt' ? ($receivedOn ?? \App\Support\OperationalDate::today()) : null);
            $this->access->audit($actor, $org, 'stock.' . $type, 'StockBatch', $id, null, ['quantity' => $qty, 'batch_no' => $batchNo]);

            return $id;
        });
    }

    /** Quantity in the warehouse that can be issued (valid, not expired), in cents. */
    public function available(string $org, string $warehouseId, string $itemId): int
    {
        return $this->validBatches($warehouseId, $itemId)->sum(fn ($b) => self::c($b->quantity));
    }

    public function reserved(string $org, string $warehouseId, string $itemId): int
    {
        return (int) DB::table('stock_reservations')->where('organization_id', $org)->where('warehouse_id', $warehouseId)
            ->where('stock_item_id', $itemId)->where('status', 'active')->get()->sum(fn ($r) => self::c($r->quantity));
    }

    private function validBatches(string $warehouseId, string $itemId, bool $lock = false)
    {
        $q = DB::table('stock_batches')->where('warehouse_id', $warehouseId)->where('stock_item_id', $itemId)
            ->where('status', 'ok')->where('quantity', '>', 0)
            ->where(function ($q) {
                $q->whereNull('expires_on')->orWhere('expires_on', '>=', \App\Support\OperationalDate::today());
            })
            ->orderByRaw('expires_on is null')->orderBy('expires_on')->orderBy('created_at');
        if ($lock) {
            $q->lockForUpdate();
        }

        return $q->get();
    }

    /**
     * Take stock FEFO. $respectReservations keeps campaign reserved stock untouched
     * (distribution to a campaign passes false and uses up its reservation instead).
     * Returns [['batch_id','batch_no','expires_on','quantity'(cents)], ...].
     */
    public function issue(string $org, string $warehouseId, string $itemId, float $qty, ?User $actor, ?string $reason = null, string $type = 'issue',
        ?string $refType = null, ?string $refId = null, bool $respectReservations = true, ?string $reservationCampaign = null): array
    {
        if (self::c($qty) <= 0) {
            $this->fail('quantity', 'الكمية يجب أن تكون أكبر من صفر.');
        }
        $this->warehouse($org, $warehouseId);
        $item = $this->item($org, $itemId);

        $taken = DB::transaction(function () use ($org, $warehouseId, $itemId, $qty, $actor, $reason, $type, $refType, $refId, $respectReservations, $item, $reservationCampaign) {
            $batches = $this->validBatches($warehouseId, $itemId, true);
            $need = self::c($qty);
            $have = $batches->sum(fn ($b) => self::c($b->quantity));
            $free = $respectReservations ? $have - $this->reserved($org, $warehouseId, $itemId) : $have;
            if ($reservationCampaign !== null) {
                $reservedByOthers=DB::table('stock_reservations')->where('organization_id',$org)->where('warehouse_id',$warehouseId)
                    ->where('stock_item_id',$itemId)->where('status','active')->where('campaign_id','!=',$reservationCampaign)->sum('quantity');
                $free=$have-self::c($reservedByOthers);
            }
            if ($need > $free) {
                $this->fail('quantity', "المخزون غير كافٍ للصنف «{$item->name}». المتاح: " . self::d(max($free, 0)) . '.');
            }
            $taken = [];
            foreach ($batches as $b) {
                if ($need <= 0) {
                    break;
                }
                $take = min($need, self::c($b->quantity));
                DB::table('stock_batches')->where('id', $b->id)->update(['quantity' => self::d(self::c($b->quantity) - $take), 'updated_at' => now()]);
                $this->movement($org, $warehouseId, $itemId, $b->id, $type, -$take, $reason, $actor, $refType, $refId);
                $taken[] = ['batch_id' => $b->id, 'batch_no' => $b->batch_no, 'expires_on' => $b->expires_on ? substr((string) $b->expires_on, 0, 10) : null, 'produced_on' => $b->produced_on, 'supplier_lot' => $b->supplier_lot, 'quantity' => $take];
                $need -= $take;
            }
            $this->access->audit($actor, $org, 'stock.' . $type, 'StockItem', $itemId, null, ['warehouse_id' => $warehouseId, 'quantity' => $qty]);

            return $taken;
        });

        $this->checkLow($org, $itemId);

        return $taken;
    }

    public function transfer(string $org, string $fromWarehouse, string $toWarehouse, string $itemId, float $qty, ?User $actor, ?string $reason = null): void
    {
        if ($fromWarehouse === $toWarehouse) {
            $this->fail('to_warehouse_id', 'اختر مستودعاً مختلفاً للنقل.');
        }
        $this->warehouse($org, $toWarehouse);
        DB::transaction(function () use ($org, $fromWarehouse, $toWarehouse, $itemId, $qty, $actor, $reason) {
            $taken = $this->issue($org, $fromWarehouse, $itemId, $qty, $actor, $reason, 'transfer_out', 'transfer', $toWarehouse);
            foreach ($taken as $t) {
                $this->receive($org, $toWarehouse, $itemId, $t['quantity'] / 100, $t['batch_no'], $t['expires_on'], $actor, $reason, 'transfer_in', producedOn: $t['produced_on'], supplierLot: $t['supplier_lot']);
            }
        });
    }

    /** A manual correction needs approval: this only creates the request. */
    public function requestAdjustment(string $org, string $batchId, float $delta, string $reason, ?User $actor): string
    {
        $b = DB::table('stock_batches')->where('id', $batchId)->where('organization_id', $org)->first();
        $b || $this->fail('batch_id', 'الدفعة غير موجودة.');
        if (trim($reason) === '') {
            $this->fail('reason', 'سبب التعديل مطلوب.');
        }
        if (self::c($delta) === 0) {
            $this->fail('delta', 'أدخل مقدار التعديل.');
        }
        if (self::c($b->quantity) + self::c($delta) < 0) {
            $this->fail('delta', 'التعديل يجعل المخزون سالباً.');
        }

        return app(ApprovalService::class)->request($org, 'stock_adjustment', ['batch_id' => $batchId, 'delta' => $delta], $reason, $actor, 'StockBatch', $batchId);
    }

    /** Called once the approval is granted. */
    public function applyAdjustment(string $org, string $batchId, float $delta, string $reason, ?User $actor): void
    {
        DB::transaction(function () use ($org, $batchId, $delta, $reason, $actor) {
            $b = DB::table('stock_batches')->where('id', $batchId)->where('organization_id', $org)->lockForUpdate()->first();
            $b || $this->fail('batch_id', 'الدفعة غير موجودة.');
            $new = self::c($b->quantity) + self::c($delta);
            if ($new < 0) {
                $this->fail('delta', 'التعديل يجعل المخزون سالباً.');
            }
            DB::table('stock_batches')->where('id', $b->id)->update(['quantity' => self::d($new), 'updated_at' => now()]);
            $this->movement($org, $b->warehouse_id, $b->stock_item_id, $b->id, 'adjustment', self::c($delta), $reason, $actor);
            $this->access->audit($actor, $org, 'stock.adjustment', 'StockBatch', $b->id, ['quantity' => $b->quantity], ['quantity' => self::d($new), 'reason' => $reason]);
        });
        $this->checkLow($org, DB::table('stock_batches')->where('id', $batchId)->value('stock_item_id'));
    }

    /** Remove the rest of a batch as damaged or expired. Needs a reason. */
    public function writeOff(string $org, string $batchId, string $kind, string $reason, ?User $actor): void
    {
        if (! in_array($kind, ['damaged', 'expired'], true)) {
            $this->fail('kind', 'النوع غير صالح.');
        }
        if (trim($reason) === '') {
            $this->fail('reason', 'السبب مطلوب.');
        }
        DB::transaction(function () use ($org, $batchId, $kind, $reason, $actor) {
            $b = DB::table('stock_batches')->where('id', $batchId)->where('organization_id', $org)->lockForUpdate()->first();
            $b || $this->fail('batch_id', 'الدفعة غير موجودة.');
            $q = self::c($b->quantity);
            if ($q > 0) {
                $this->movement($org, $b->warehouse_id, $b->stock_item_id, $b->id, $kind, -$q, $reason, $actor);
            }
            DB::table('stock_batches')->where('id', $b->id)->update(['quantity' => '0.00', 'status' => $kind, 'updated_at' => now()]);
            $this->access->audit($actor, $org, 'stock.' . $kind, 'StockBatch', $b->id, ['quantity' => $b->quantity], ['status' => $kind, 'reason' => $reason]);
        });
        $this->checkLow($org, DB::table('stock_batches')->where('id', $batchId)->value('stock_item_id'));
    }

    public function reserve(string $org, string $campaignId, string $itemId, string $warehouseId, float $qty, ?User $actor): string
    {
        if (self::c($qty) <= 0) {
            $this->fail('quantity', 'الكمية يجب أن تكون أكبر من صفر.');
        }
        if (! DB::table('campaigns')->where('id', $campaignId)->where('organization_id', $org)->exists()) {
            $this->fail('campaign_id', 'الحملة غير موجودة.');
        }
        $this->warehouse($org, $warehouseId);
        $this->item($org, $itemId);

        return DB::transaction(function () use ($org, $campaignId, $itemId, $warehouseId, $qty, $actor) {
            $campaign = DB::table('campaigns')->where('organization_id',$org)->where('id',$campaignId)->whereNull('deleted_at')
                ->lockForUpdate()->first();
            if (!$campaign || in_array($campaign->status,['closed','cancelled'],true)) {
                $this->fail('campaign_id',__('لا يمكن الحجز لحملة مغلقة أو ملغاة.'));
            }
            $plans=DB::table('campaign_stock_plans as plan')->join('campaign_aid_items as item','item.id','=','plan.campaign_aid_item_id')
                ->where('item.campaign_id',$campaignId);
            if ((clone $plans)->exists()) {
                $planned=self::c($plans->where('plan.stock_item_id',$itemId)->sum('plan.planned_quantity'));
                $reserved=self::c(DB::table('stock_reservations')->where('campaign_id',$campaignId)->where('stock_item_id',$itemId)
                    ->where('status','active')->sum('quantity'));
                if ($planned <= 0 || $reserved+self::c($qty)>$planned) {
                    $this->fail('quantity','الحجز يتجاوز خطة الصنف في الحملة.');
                }
            }
            // serialise reservations on this warehouse/item
            DB::table('stock_batches')->where('warehouse_id', $warehouseId)->where('stock_item_id', $itemId)->lockForUpdate()->get();
            $free = $this->available($org, $warehouseId, $itemId) - $this->reserved($org, $warehouseId, $itemId);
            if (self::c($qty) > $free) {
                $this->fail('quantity', 'الكمية المتاحة للحجز: ' . self::d(max($free, 0)) . '.');
            }
            $id = (string) Str::uuid();
            DB::table('stock_reservations')->insert(['id' => $id, 'organization_id' => $org, 'campaign_id' => $campaignId, 'stock_item_id' => $itemId,
                'warehouse_id' => $warehouseId, 'quantity' => self::d(self::c($qty)), 'created_by' => $actor?->id, 'created_at' => now(), 'updated_at' => now()]);
            $this->access->audit($actor, $org, 'stock.reserved', 'Campaign', $campaignId, null, ['item' => $itemId, 'quantity' => $qty]);

            return $id;
        });
    }

    /** Called by the campaign transition while the campaign row is locked. */
    public function releaseCampaign(string $organization, string $campaign): int
    {
        return DB::table('stock_reservations')->where('organization_id',$organization)->where('campaign_id',$campaign)
            ->where('status','active')->update(['status'=>'released','updated_at'=>now()]);
    }

    public function release(string $org, string $reservationId, ?User $actor): void
    {
        $n = DB::table('stock_reservations')->where('id', $reservationId)->where('organization_id', $org)->where('status', 'active')
            ->update(['status' => 'released', 'updated_at' => now()]);
        $n || $this->fail('reservation', 'الحجز غير موجود أو أُفرج عنه مسبقاً.');
        $this->access->audit($actor, $org, 'stock.reservation_released', 'StockReservation', $reservationId);
    }

    /**
     * Called inside a delivery. For each aid type that is linked to a stock item, and only when
     * the center has a warehouse, take the stock FEFO. Not tracked = nothing happens.
     * Not enough stock = the whole delivery is refused.
     */
    public function consumeForDelivery(string $org, string $campaignId, string $centerId, array $quantities, string $receiptId, ?User $actor): void
    {
        $warehouse=DB::table('warehouses')->where('organization_id',$org)->where('center_id',$centerId)
            ->where('is_active',true)->orderBy('created_at')->orderBy('id')->first();
        $plan=DB::table('campaign_stock_plans as plan')->join('campaign_aid_items as aid','aid.id','=','plan.campaign_aid_item_id')
            ->where('aid.organization_id',$org)->where('aid.campaign_id',$campaignId)
            ->get(['plan.stock_item_id','plan.units_per_entitlement','aid.aid_type_id'])->groupBy('aid_type_id');
        $deductions=[];
        foreach ($quantities as $aidTypeId=>$quantity) {
            if (self::c($quantity)<=0) {
                continue;
            }
            if ($lines=$plan->get($aidTypeId)) {
                if (!$warehouse) {
                    $this->fail('stock','اربط المركز بمستودع نشط قبل تسليم أصناف هذه الحملة.');
                }
                foreach ($lines as $line) {
                    $id=$line->stock_item_id;
                    $deductions[$id]=($deductions[$id] ?? 0)+self::c((float)$quantity*(float)$line->units_per_entitlement);
                }
            } elseif ($warehouse) {
                $id=DB::table('stock_items')->where('organization_id',$org)->where('aid_type_id',$aidTypeId)
                    ->where('is_active',true)->orderBy('id')->value('id');
                if ($id) {
                    $deductions[$id]=($deductions[$id] ?? 0)+self::c($quantity);
                }
            }
        }
        ksort($deductions);
        foreach ($deductions as $id=>$left) {
            if ($left<=0) {
                continue;
            }
            $this->issue($org,$warehouse->id,$id,$left/100,$actor,null,'issue','delivery',$receiptId,false,$campaignId);
            $res = DB::table('stock_reservations')->where('organization_id', $org)->where('campaign_id', $campaignId)->where('warehouse_id', $warehouse->id)
                ->where('stock_item_id', $id)->where('status', 'active')->orderBy('created_at')->lockForUpdate()->get();
            foreach ($res as $r) {
                if ($left <= 0) {
                    break;
                }
                $use = min($left, self::c($r->quantity));
                $rest = self::c($r->quantity) - $use;
                DB::table('stock_reservations')->where('id', $r->id)->update(['quantity' => self::d($rest), 'status' => $rest > 0 ? 'active' : 'released', 'updated_at' => now()]);
                $left -= $use;
            }
        }
    }

    /** Record a physical return against the exact batches issued for the receipt. */
    public function returnDeliveryStock(string $org, string $receiptId, User $actor, string $reason): int
    {
        $issues = DB::table('stock_movements')->where('organization_id', $org)
            ->where('reference_type', 'delivery')->where('reference_id', $receiptId)->where('type', 'issue')->where('quantity', '<', 0)
            ->orderBy('batch_id')->get();
        foreach ($issues as $issue) {
            $batch = DB::table('stock_batches')->where('organization_id', $org)->where('id', $issue->batch_id)->lockForUpdate()->first();
            if (! $batch) {
                $this->fail('stock', \App\Support\LocalizedText::display('تعذّرت مطابقة دفعة المخزون مع الإيصال.'));
            }
            $quantity = -self::c($issue->quantity);
            DB::table('stock_batches')->where('id', $batch->id)->update([
                'quantity' => self::d(self::c($batch->quantity) + $quantity), 'updated_at' => now(),
            ]);
            $this->movement($org, $issue->warehouse_id, $issue->stock_item_id, $batch->id, 'adjustment', $quantity, $reason, $actor, 'delivery_cancellation', $receiptId);
        }

        return $issues->count();
    }

    /** Items whose total valid stock is at or under the threshold. */
    public function lowStock(string $org): array
    {
        $out = [];
        foreach (DB::table('stock_items')->where('organization_id', $org)->where('is_active', true)->where('low_stock_threshold', '>', 0)->get() as $i) {
            $total = (int) DB::table('stock_batches')->where('stock_item_id', $i->id)->where('status', 'ok')->get()->sum(fn ($b) => self::c($b->quantity));
            if ($total <= self::c($i->low_stock_threshold)) {
                $out[] = ['item' => $i, 'total' => self::d($total)];
            }
        }

        return $out;
    }

    public function expiring(string $org, int $days = 30)
    {
        return DB::table('stock_batches')->join('stock_items', 'stock_items.id', '=', 'stock_batches.stock_item_id')
            ->join('warehouses', 'warehouses.id', '=', 'stock_batches.warehouse_id')
            ->where('stock_batches.organization_id', $org)->where('stock_batches.status', 'ok')->where('stock_batches.quantity', '>', 0)
            ->whereNotNull('stock_batches.expires_on')->where('stock_batches.expires_on', '<=', now(\App\Support\OperationalDate::timezone())->addDays($days)->toDateString())
            ->orderBy('stock_batches.expires_on')
            ->select('stock_batches.*', 'stock_items.name as item_name', 'warehouses.name as warehouse_name')->get();
    }

    private function checkLow(string $org, ?string $itemId): void
    {
        if (! $itemId) {
            return;
        }
        foreach ($this->lowStock($org) as $row) {
            if ($row['item']->id === $itemId) {
                app(NotificationService::class)->toPermission($org, 'inventory.view', 'low_stock', 'مخزون منخفض: ' . $row['item']->name,
                    'الكمية المتبقية ' . $row['total'], '/admin/inventory', true);
            }
        }
    }

    /** Used by the daily command. Returns [low, expiring] notification counts. */
    public function sendAlerts(string $org): array
    {
        $n = app(NotificationService::class);
        $low = 0;
        foreach ($this->lowStock($org) as $row) {
            $low += $n->toPermission($org, 'inventory.view', 'low_stock', 'مخزون منخفض: ' . $row['item']->name, 'الكمية المتبقية ' . $row['total'], '/admin/inventory', true);
        }
        $exp = $this->expiring($org);
        $e = 0;
        if ($exp->count() > 0) {
            $e = $n->toPermission($org, 'inventory.view', 'expiring', 'دفعات تقترب من الانتهاء (' . $exp->count() . ')', 'خلال 30 يوماً أو منتهية.', '/admin/inventory', true);
        }

        return [$low, $e];
    }
}
