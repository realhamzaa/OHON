<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('households', function (Blueprint $table) {
            $table->string('name', 200)->nullable();
            $table->string('phone', 30)->nullable();
        });
        Schema::table('areas', function (Blueprint $table) {
            $table->string('name_en', 150)->nullable();
            $table->foreignUuid('merged_into_id')->nullable()->constrained('areas')->restrictOnDelete();
            $table->index(['organization_id', 'merged_into_id'], 'registry_area_alias');
        });
        Schema::table('organizations', function (Blueprint $table) {
            $table->boolean('is_demo')->default(false);
            $table->unsignedBigInteger('next_beneficiary_number')->nullable();
        });
        Schema::table('import_batches', fn (Blueprint $table) => $table->uuid('confirm_token')->nullable());
        DB::statement('CREATE INDEX registry_phone ON beneficiaries (organization_id, phone) WHERE deleted_at IS NULL');
        DB::statement('CREATE INDEX registry_override_area ON beneficiaries (organization_id, override_area_id) WHERE deleted_at IS NULL');
        DB::statement('CREATE INDEX registry_current_area ON household_addresses (organization_id, area_id, household_id) WHERE valid_to IS NULL');
        DB::statement('CREATE INDEX registry_household_entitlements ON entitlements (organization_id, household_id, id)');
        $collation = DB::getDriverName() === 'pgsql' ? ' COLLATE "C"' : ' COLLATE NOCASE';
        DB::statement("CREATE INDEX registry_name_prefix ON beneficiaries (organization_id, lower(full_name){$collation}, beneficiary_number) WHERE deleted_at IS NULL");
    }

    public function down(): void
    {
        foreach (['registry_phone', 'registry_override_area', 'registry_current_area', 'registry_household_entitlements', 'registry_name_prefix'] as $index) {
            DB::statement("DROP INDEX {$index}");
        }
        Schema::table('import_batches', fn (Blueprint $table) => $table->dropColumn('confirm_token'));
        Schema::table('households', fn (Blueprint $table) => $table->dropColumn(['name', 'phone']));
        Schema::table('areas', function (Blueprint $table) {
            $table->dropForeign(['merged_into_id']);
            $table->dropIndex('registry_area_alias');
            $table->dropColumn(['name_en', 'merged_into_id']);
        });
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn(['is_demo', 'next_beneficiary_number']));
    }
};
