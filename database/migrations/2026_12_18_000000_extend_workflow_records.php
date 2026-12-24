<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('household_residents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('household_id')->constrained()->restrictOnDelete();
            $table->string('national_id', 30);
            $table->string('name', 200);
            $table->string('relationship', 40);
            $table->string('phone', 30)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 12)->nullable();
            $table->foreignUuid('linked_beneficiary_id')->nullable()->constrained('beneficiaries')->restrictOnDelete();
            $table->timestampTz('left_at')->nullable();
            $table->timestampsTz();
            $table->index(['household_id', 'left_at']);
        });
        DB::statement('CREATE UNIQUE INDEX household_residents_current_id ON household_residents (organization_id, national_id) WHERE left_at IS NULL');
        Schema::table('centers', fn (Blueprint $table) => $table->foreignUuid('area_id')->nullable()->constrained()->restrictOnDelete());
        Schema::table('areas', fn (Blueprint $table) => $table->unsignedInteger('display_order')->default(0));
        Schema::table('users', function (Blueprint $table) {
            $table->string('national_id', 30)->nullable()->unique();
            $table->string('mobile', 30)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 12)->nullable();
            $table->foreignUuid('area_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('address_line', 500)->nullable();
            $table->string('photo_path')->nullable();
        });
        Schema::table('approval_requests', function (Blueprint $table) {
            $table->foreignUuid('center_id')->nullable()->constrained()->restrictOnDelete();
            $table->json('policy_snapshot')->nullable();
        });
        Schema::create('operation_approval_policies', function (Blueprint $table) {
            $table->foreignUuid('organization_id')->constrained()->restrictOnDelete();
            $table->string('action', 40);
            $table->json('steps');
            $table->primary(['organization_id','action']);
        });
        Schema::table('stock_items', function (Blueprint $table) {
            $table->string('name_en', 150)->nullable();
            $table->string('category', 120)->nullable();
            $table->text('description')->nullable();
            $table->text('specifications')->nullable();
        });
        Schema::table('campaigns', fn (Blueprint $table) => $table->foreignUuid('owner_center_id')->nullable()->constrained('centers')->restrictOnDelete());
        Schema::table('entitlement_items', fn (Blueprint $table) => $table->json('eligibility_snapshot')->nullable());
        Schema::create('campaign_stock_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('campaign_aid_item_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('stock_item_id')->constrained()->restrictOnDelete();
            $table->decimal('planned_quantity', 12, 2);
            $table->decimal('units_per_entitlement', 12, 2)->default(1);
            $table->unique(['campaign_aid_item_id', 'stock_item_id']);
        });
        Schema::table('import_rows', function (Blueprint $table) {
            $table->string('original_sheet', 100)->nullable();
            $table->text('mother_resolution')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('import_rows', fn (Blueprint $table) => $table->dropColumn(['original_sheet', 'mother_resolution']));
        Schema::dropIfExists('campaign_stock_plans');
        Schema::table('entitlement_items', fn (Blueprint $table) => $table->dropColumn('eligibility_snapshot'));
        Schema::table('campaigns', function (Blueprint $table) { $table->dropForeign(['owner_center_id']); $table->dropColumn('owner_center_id'); });
        Schema::table('stock_items', fn (Blueprint $table) => $table->dropColumn(['name_en', 'category', 'description', 'specifications']));
        Schema::dropIfExists('operation_approval_policies');
        Schema::table('approval_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('center_id');
            $table->dropColumn('policy_snapshot');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('area_id');
            $table->dropUnique(['national_id']);
            $table->dropColumn(['national_id','mobile','date_of_birth','gender','address_line','photo_path']);
        });
        Schema::table('areas', fn (Blueprint $table) => $table->dropColumn('display_order'));
        Schema::table('centers', fn (Blueprint $table) => $table->dropConstrainedForeignId('area_id'));
        Schema::dropIfExists('household_residents');
    }
};
