<?php

namespace App\Modules\Core\Services;

use Illuminate\Support\Facades\DB;

class PublicReference
{
    public const KINDS = [
        'beneficiary' => ['B', 'beneficiaries', 'beneficiary_number', 'المستفيدون'],
        'household' => ['F', 'households', 'code', 'الأسر'],
        'campaign' => ['CMP', 'campaigns', 'code', 'الحملات'],
        'aid_type' => ['AID', 'aid_types', 'code', 'أنواع المساعدة'],
        'center' => ['CTR', 'centers', 'code', 'المراكز'],
        'area' => ['GEO', 'areas', 'code', 'المناطق'],
        'warehouse' => ['WH', 'warehouses', 'code', 'المستودعات'],
        'item' => ['ITM', 'stock_items', 'code', 'الأصناف'],
        'batch' => ['LOT', 'stock_batches', 'batch_no', 'الدفعات'],
        'receipt' => ['DLV', 'distribution_receipts', 'public_reference', 'إيصالات التسليم'],
        'movement' => ['MOV', 'stock_movements', 'public_reference', 'حركات المخزون'],
    ];

    public function independent(string $organization, string $kind): string
    {
        $settings = DB::table('organizations')->where('id', $organization)->value('reference_prefixes');
        $prefix = json_decode($settings ?? '{}', true)[$kind] ?? self::KINDS[$kind][0];

        return $prefix.'-'.\Illuminate\Support\Str::ulid();
    }

    public function next(string $organization, string $kind): string
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Generate a reference inside the record transaction.');
        }

        [$default, $table, $column] = self::KINDS[$kind];
        $settings = DB::table('organizations')->where('id', $organization)->value('reference_prefixes');
        $prefix = json_decode($settings ?? '{}', true)[$kind] ?? $default;
        $key = ['organization_id' => $organization, 'kind' => $kind];
        DB::table('reference_sequences')->insertOrIgnore($key + ['last' => 0]);
        $sequence = DB::table('reference_sequences')->where($key);
        $number = (int) $sequence->lockForUpdate()->first()->last;
        if ($number === 0 && $kind === 'beneficiary') {
            // Continue the established beneficiary sequence after upgrade.
            $number = max(0, (int) DB::table('organizations')->where('id', $organization)->value('next_beneficiary_number') - 1);
            if ($number === 0) {
                $pattern = DB::getDriverName() === 'pgsql' ? "beneficiary_number ~ '^B-[0-9]{1,15}$'"
                    : "beneficiary_number GLOB 'B-[0-9]*' AND LENGTH(beneficiary_number) <= 17 AND SUBSTR(beneficiary_number, 3) NOT GLOB '*[^0-9]*'";
                $number = (int) DB::table('beneficiaries')->where('organization_id', $organization)->whereRaw($pattern)
                    ->max(DB::raw('CAST(SUBSTR(beneficiary_number, 3) AS BIGINT)'));
            }
        }
        do {
            $reference = sprintf('%s-%06d', $prefix, ++$number);
        } while (DB::table($table)->where('organization_id', $organization)->where($column, $reference)->exists());
        $sequence->update(['last' => $number]);

        return $reference;
    }
}
