<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', fn (Blueprint $table) => $table->json('intake_required_fields')->nullable());
        $sqlite = DB::getDriverName() === 'sqlite';
        if ($sqlite) {
            DB::statement('DROP INDEX household_residents_current_id');
        }
        Schema::table('household_residents', function (Blueprint $table) {
            $table->foreignUuid('parent_beneficiary_id')->nullable()->constrained('beneficiaries')->restrictOnDelete();
            $table->index(['household_id', 'parent_beneficiary_id', 'left_at'], 'household_residents_parent_current');
        });
        if ($sqlite) {
            DB::statement('CREATE UNIQUE INDEX household_residents_current_id ON household_residents (organization_id, national_id) WHERE left_at IS NULL');
        }
    }

    public function down(): void
    {
        $sqlite = DB::getDriverName() === 'sqlite';
        if ($sqlite) {
            DB::statement('DROP INDEX household_residents_current_id');
        }
        Schema::table('household_residents', function (Blueprint $table) {
            $table->dropIndex('household_residents_parent_current');
            $table->dropConstrainedForeignId('parent_beneficiary_id');
        });
        if ($sqlite) {
            DB::statement('CREATE UNIQUE INDEX household_residents_current_id ON household_residents (organization_id, national_id) WHERE left_at IS NULL');
        }
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn('intake_required_fields'));
    }
};
