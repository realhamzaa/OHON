<?php

namespace App\Modules\Distribution\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** One row per effective delivery, even if several relatives shared the same receipt. */
final class AssistanceHistory
{
    public function forPerson(string $org, string $beneficiary): Builder
    {
        return $this->query($org, $beneficiary, null);
    }

    public function forHousehold(string $org, string $household): Builder
    {
        return $this->query($org, null, $household);
    }

    private function query(string $org, ?string $person, ?string $household): Builder
    {
        $people = DB::table('beneficiaries')->where('organization_id', $org);
        if ($person !== null) {
            $people->where('id', $person);
        } else {
            $people->whereIn('id', DB::table('household_members')->select('beneficiary_id')
                ->where('organization_id', $org)->where('household_id', $household)->whereNull('left_at'));
        }

        $identities = (clone $people)->select('national_id');
        if ($household !== null) {
            $identities->unionAll(DB::table('household_residents')->select('national_id')
                ->where('organization_id', $org)->where('household_id', $household)->whereNull('left_at'));
        }
        // A simplified resident may have an independent record from an earlier period.
        $ids = $person !== null ? [$person] : DB::table('beneficiaries')->select('id')->where('organization_id', $org)
            ->whereIn('national_id', $identities);

        return DB::table('entitlement_deliveries as d')
            ->join('entitlements as e', 'e.id', '=', 'd.entitlement_id')
            ->join('entitlement_items as item', 'item.id', '=', 'd.entitlement_item_id')
            ->leftJoin('distribution_receipts as r', 'r.id', '=', 'd.receipt_id')
            ->where('d.organization_id', $org)->where('e.organization_id', $org)
            ->where('d.quantity', '>', 0)->whereNull('r.cancelled_at')
            ->where(function (Builder $scope) use ($household, $org, $ids, $identities) {
                $scope->whereIn('e.beneficiary_id', $ids);
                if ($household !== null) {
                    $scope->orWhere('e.household_id', $household);
                }
                $scope->orWhereExists($this->membersAtDelivery('household_members', 'joined_at', $org)
                    ->whereIn('m.beneficiary_id', $ids));
                $scope->orWhereExists($this->membersAtDelivery('household_residents', 'created_at', $org)
                    ->where(function (Builder $match) use ($ids, $identities) {
                        $match->whereIn('m.linked_beneficiary_id', $ids)
                            ->orWhere(fn (Builder $q) => $q->whereNull('m.linked_beneficiary_id')
                                ->whereIn('m.national_id', $identities));
                    }));
            });
    }

    private function membersAtDelivery(string $table, string $since, string $org): Builder
    {
        // Membership is a half-open interval. A transfer ends the previous period.
        return DB::table($table.' as m')->selectRaw('1')
            ->where('m.organization_id', $org)->whereColumn('m.household_id', 'e.household_id')
            ->whereColumn('m.'.$since, '<=', 'd.created_at')
            ->where(fn (Builder $period) => $period->whereNull('m.left_at')
                ->orWhereColumn('m.left_at', '>', 'd.created_at'));
    }
}
