<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** table => list of column lists that are filtered / sorted often */
    private const INDEXES = [
        'entitlements' => [['campaign_id', 'status'], ['beneficiary_id'], ['household_id']],
        'entitlement_items' => [['entitlement_id']],
        'entitlement_deliveries' => [['entitlement_id'], ['receipt_id']],
        'distribution_assignments' => [['campaign_id', 'center_id'], ['entitlement_id']],
        'distribution_receipts' => [['organization_id', 'created_at'], ['campaign_id']],
        'beneficiaries' => [['organization_id', 'full_name']],
        'household_members' => [['household_id'], ['beneficiary_id']],
        'household_addresses' => [['household_id', 'valid_to']],
        'audit_logs' => [['organization_id', 'created_at'], ['organization_id', 'action']],
        'stock_movements' => [['organization_id', 'created_at']],
        'stock_batches' => [['organization_id', 'stock_item_id']],
        'approval_requests' => [['organization_id', 'status']],
        'ohon_notifications' => [['user_id', 'read_at']],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $sets) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($sets as $cols) {
                if (! Schema::hasColumns($table, $cols) || Schema::hasIndex($table, $cols)) {
                    continue;
                }
                Schema::table($table, fn (Blueprint $t) => $t->index($cols, 'ohon_' . $table . '_' . implode('_', $cols)));
            }
        }

        // PostgreSQL only: the database itself refuses to change or delete audit rows.
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::unprepared("CREATE OR REPLACE FUNCTION ohon_block_audit_change() RETURNS trigger AS \$\$ BEGIN RAISE EXCEPTION 'audit_logs is append-only'; END; \$\$ LANGUAGE plpgsql");
            DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_append_only ON audit_logs');
            DB::unprepared('CREATE TRIGGER audit_logs_append_only BEFORE UPDATE OR DELETE ON audit_logs FOR EACH ROW EXECUTE FUNCTION ohon_block_audit_change()');
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_append_only ON audit_logs');
            DB::unprepared('DROP FUNCTION IF EXISTS ohon_block_audit_change()');
        }
        foreach (self::INDEXES as $table => $sets) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($sets as $cols) {
                $name = 'ohon_' . $table . '_' . implode('_', $cols);
                if (Schema::hasIndex($table, $name)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
                }
            }
        }
    }
};
