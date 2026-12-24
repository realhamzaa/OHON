<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Dependency order, no self-references.
    public function up(): void
    {
        Schema::create('distribution_assignments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('campaign_id');
            $table->uuid('entitlement_id');
            $table->uuid('center_id');
            $table->string('source', 10)->default('auto'); // auto | manual
            $table->timestampsTz();

            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->foreign('campaign_id')->references('id')->on('campaigns')->restrictOnDelete();
            $table->foreign('entitlement_id')->references('id')->on('entitlements')->restrictOnDelete();
            $table->foreign('center_id')->references('id')->on('centers')->restrictOnDelete();
            // one assignment per entitlement = a beneficiary/household appears once per campaign
            $table->unique(['campaign_id', 'entitlement_id']);
            $table->index(['campaign_id', 'center_id']);
        });

        Schema::create('assignment_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('assignment_id');
            $table->uuid('from_center_id')->nullable();
            $table->uuid('to_center_id');
            $table->unsignedBigInteger('changed_by')->nullable();
            $table->text('reason');
            $table->boolean('after_approval')->default(false);
            $table->timestampTz('created_at')->useCurrent();

            $table->foreign('assignment_id')->references('id')->on('distribution_assignments')->restrictOnDelete();
            $table->index('assignment_id');
        });

        Schema::create('distribution_receipts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('campaign_id');
            $table->uuid('entitlement_id');
            $table->uuid('center_id');
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->string('recipient_name', 200);
            $table->string('recipient_national_id', 30);
            $table->boolean('is_proxy')->default(false); // collected by someone other than the head/beneficiary
            $table->string('request_key', 100); // sent by the device once per confirm press
            $table->timestampTz('created_at')->useCurrent();

            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->foreign('campaign_id')->references('id')->on('campaigns')->restrictOnDelete();
            $table->foreign('entitlement_id')->references('id')->on('entitlements')->restrictOnDelete();
            $table->foreign('center_id')->references('id')->on('centers')->restrictOnDelete();
            $table->unique(['organization_id', 'request_key']);
        });

        Schema::table('entitlement_deliveries', function (Blueprint $table) {
            $table->uuid('receipt_id')->nullable();
            $table->foreign('receipt_id')->references('id')->on('distribution_receipts')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('entitlement_deliveries', function (Blueprint $table) {
            $table->dropForeign(['receipt_id']);
            $table->dropColumn('receipt_id');
        });
        Schema::dropIfExists('distribution_receipts');
        Schema::dropIfExists('assignment_changes');
        Schema::dropIfExists('distribution_assignments');
    }
};
