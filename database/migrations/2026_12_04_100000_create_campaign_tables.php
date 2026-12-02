<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Tables are created in dependency order; no table references itself.
    public function up(): void
    {
        Schema::create('aid_types', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->string('name', 150);
            $table->string('code', 50);
            $table->string('unit', 30)->default('unit'); // parcel, liter, ILS, ...
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->unique(['organization_id', 'code']);
        });

        Schema::create('campaigns', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->string('name', 200);
            $table->string('code', 50);
            $table->string('status', 20)->default('draft'); // draft, preparing, approved, active, closed, cancelled
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->unique(['organization_id', 'code']);
            $table->index(['organization_id', 'status']);
        });

        Schema::create('campaign_aid_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('campaign_id');
            $table->uuid('aid_type_id');
            $table->string('mode', 20)->default('individual'); // individual | household
            $table->decimal('base_quantity', 12, 2)->default(0);
            $table->decimal('per_member_quantity', 12, 2)->default(0); // added per household member
            $table->json('eligibility_rules')->nullable();
            $table->timestampsTz();

            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->foreign('campaign_id')->references('id')->on('campaigns')->restrictOnDelete();
            $table->foreign('aid_type_id')->references('id')->on('aid_types')->restrictOnDelete();
            $table->unique(['campaign_id', 'aid_type_id']);
        });

        Schema::create('entitlements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('campaign_id');
            $table->uuid('beneficiary_id')->nullable(); // individual entitlement
            $table->uuid('household_id')->nullable();   // household entitlement
            $table->unsignedInteger('member_count')->nullable(); // snapshot at generation
            $table->string('status', 20)->default('open'); // open, partial, complete, closed
            $table->text('closed_reason')->nullable();
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();

            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->foreign('campaign_id')->references('id')->on('campaigns')->restrictOnDelete();
            $table->foreign('beneficiary_id')->references('id')->on('beneficiaries')->restrictOnDelete();
            $table->foreign('household_id')->references('id')->on('households')->restrictOnDelete();
            $table->unique(['campaign_id', 'beneficiary_id']);
            $table->unique(['campaign_id', 'household_id']);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE entitlements ADD CONSTRAINT entitlements_one_target CHECK ((beneficiary_id IS NULL) <> (household_id IS NULL))');
        }

        Schema::create('entitlement_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('entitlement_id');
            $table->uuid('aid_type_id');
            $table->decimal('entitled_quantity', 12, 2);
            $table->decimal('delivered_quantity', 12, 2)->default(0);
            $table->timestampsTz();

            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->foreign('entitlement_id')->references('id')->on('entitlements')->restrictOnDelete();
            $table->foreign('aid_type_id')->references('id')->on('aid_types')->restrictOnDelete();
            $table->unique(['entitlement_id', 'aid_type_id']);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE entitlement_items ADD CONSTRAINT entitlement_items_delivered_range CHECK (delivered_quantity >= 0 AND delivered_quantity <= entitled_quantity)');
        }

        // Every delivered quantity is recorded here; undelivered quantities are never written.
        Schema::create('entitlement_deliveries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('entitlement_id');
            $table->uuid('entitlement_item_id');
            $table->decimal('quantity', 12, 2);
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->uuid('center_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->foreign('entitlement_id')->references('id')->on('entitlements')->restrictOnDelete();
            $table->foreign('entitlement_item_id')->references('id')->on('entitlement_items')->restrictOnDelete();
            $table->foreign('center_id')->references('id')->on('centers')->nullOnDelete();
            $table->index(['entitlement_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entitlement_deliveries');
        Schema::dropIfExists('entitlement_items');
        Schema::dropIfExists('entitlements');
        Schema::dropIfExists('campaign_aid_items');
        Schema::dropIfExists('campaigns');
        Schema::dropIfExists('aid_types');
    }
};
