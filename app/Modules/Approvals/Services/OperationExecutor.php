<?php

namespace App\Modules\Approvals\Services;

use App\Models\User;
use App\Modules\Access\Services\AccessService;
use App\Modules\Access\Services\StaffOperations;
use App\Modules\Campaigns\Models\AidType;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Services\CampaignService;
use App\Modules\Core\Models\Center;
use App\Modules\Distribution\Models\DistributionAssignment;
use App\Modules\Distribution\Services\AssignmentService;
use App\Modules\Inventory\Services\InventoryService;

class OperationExecutor
{
    public function apply(string $organization, string $action, array $data, ?string $center, User $actor): mixed
    {
        abort_unless($actor->is_active, 403);
        if (str_starts_with($action, 'employee_')) {
            $staff = app(StaffOperations::class);

            return match ($action) {
                'employee_add' => isset($data['employee_id'])
                    ? $staff->addExisting($organization, $center, $data['employee_id'], $data['role_id'], $actor)
                    : $staff->create($organization, $center, $data['profile'], $data['credentials'], $data['role_id'], $actor),
                'employee_edit' => $staff->edit($organization, $center, $data['employee_id'], $data['profile'], $actor),
                'employee_role' => $staff->changeRole($organization, $center, $data['employee_id'], $data['role_id'], $actor),
            };
        }
        $access = app(AccessService::class);
        if (str_starts_with($action, 'campaign_') || $action === 'distribution_event') {
            $permission = match (true) {
                $action === 'distribution_event' && isset($data['assignment_id']) => 'assignments.reassign',
                $action === 'campaign_publish' && $data['to'] === 'approved' => 'campaigns.approve',
                $action === 'campaign_publish' && $data['to'] === 'cancelled' => 'campaigns.cancel',
                default => 'campaigns.manage',
            };
            $centerDraft = $center && ($action === 'campaign_create' || ($action === 'campaign_edit' && isset($data['dates'])))
                && $access->can($actor, $organization, 'center.manage', $center);
            abort_unless($centerDraft || $access->can($actor, $organization, $permission), 403);
            $campaigns = app(CampaignService::class);
            if ($action === 'campaign_create') {
                return $campaigns->create($organization, $data['name'], $data['code'] ?? null, $data['starts_on'] ?? null, $data['ends_on'] ?? null, $center);
            }
            $campaign = Campaign::where('organization_id', $organization)->lockForUpdate()->findOrFail($data['campaign_id']);
            if ($centerDraft) {
                abort_unless($campaign->owner_center_id === $center && in_array($campaign->status, ['draft', 'preparing'], true), 403);
            }
            if ($action === 'campaign_publish') {
                return $campaigns->transition($campaign, $data['to'], $actor, $data['reason'] ?? null);
            }
            if ($action === 'distribution_event') {
                $service = app(AssignmentService::class);
                if (isset($data['dates'], $data['daily_capacity'])) {
                    return $service->schedule($campaign, $data['dates'], $data['daily_capacity'], $actor, $data['early_delivery'] ?? null);
                }
                if (isset($data['early_delivery']) && ! isset($data['assignment_id'])) {
                    $service->changePolicy($campaign, $data['early_delivery'], $actor);

                    return ['policy_updated' => true];
                }
                if (! isset($data['assignment_id'])) {
                    return $service->generate($campaign);
                }
                $assignment = DistributionAssignment::where('campaign_id', $campaign->id)->findOrFail($data['assignment_id']);
                $target = Center::where('organization_id', $organization)->findOrFail($data['center_id']);

                return $service->reassign($assignment, $target, $data['reason'], $actor, $data['scheduled_on'] ?? null);
            }
            if (isset($data['dates'])) {
                abort_if(in_array($campaign->status, ['closed', 'cancelled'], true), 409);
                $before = $campaign->only(['starts_on', 'ends_on']);
                $campaign->update($data['dates']);
                $access->audit($actor, $organization, 'campaign.dates_updated', 'Campaign', $campaign->id, $before, $data['dates']);

                return $campaign;
            }
            $type = AidType::where('organization_id', $organization)->where('is_active', true)->findOrFail($data['aid_type_id']);

            return $campaigns->setAidItem($campaign, $type, $data['mode'], (float) $data['base_quantity'],
                (float) ($data['per_member_quantity'] ?? 0), $data['rules'] ?? null, $data['stock_plan'] ?? null);
        }
        abort_unless($access->can($actor, $organization, 'inventory.manage'), 403);
        $inventory = app(InventoryService::class);
        foreach (['warehouse_id', 'to_warehouse_id'] as $key) {
            if (isset($data[$key])) {
                $inventory->assertWarehouseAccess($organization, $actor, $data[$key]);
            }
        }
        if (isset($data['batch_id'])) {
            $inventory->assertBatchAccess($organization, $actor, $data['batch_id']);
        }
        if (isset($data['reservation_id'])) {
            $inventory->assertReservationAccess($organization, $actor, $data['reservation_id']);
        }

        return match ($action) {
            'stock_record' => isset($data['item_id'])
                ? $inventory->updateCatalogItem($organization, $data['item_id'], $data['catalog'])
                : $inventory->createItem($organization, $data['name'], $data['code'] ?? null, $data['unit'] ?? 'unit',
                    (float) ($data['low_stock_threshold'] ?? 0), $data['aid_type_id'] ?? null, $data['catalog'] ?? []),
            'stock_receive' => $inventory->receive($organization, $data['warehouse_id'], $data['stock_item_id'],
                (float) $data['quantity'], $data['batch_no'] ?? null, $data['expires_on'] ?? null, $actor, $data['reason'] ?? null,
                producedOn: $data['produced_on'] ?? null, receivedOn: $data['received_on'] ?? null, supplierLot: $data['supplier_lot'] ?? null),
            'stock_move' => match ($data['movement']) {
                'issue' => $inventory->issue($organization, $data['warehouse_id'], $data['stock_item_id'], (float) $data['quantity'], $actor, $data['reason']),
                'transfer' => $inventory->transfer($organization, $data['warehouse_id'], $data['to_warehouse_id'], $data['stock_item_id'], (float) $data['quantity'], $actor, $data['reason'] ?? null),
                'writeoff' => $inventory->writeOff($organization, $data['batch_id'], $data['kind'], $data['reason'], $actor),
            },
            'stock_reserve' => isset($data['reservation_id']) ? $inventory->release($organization,$data['reservation_id'],$actor)
                : $inventory->reserve($organization,$data['campaign_id'],$data['stock_item_id'],$data['warehouse_id'],(float) $data['quantity'],$actor),
            'stock_adjustment' => $inventory->applyAdjustment($organization,$data['batch_id'],(float) $data['delta'],$data['reason'],$actor),
        };
    }
}
