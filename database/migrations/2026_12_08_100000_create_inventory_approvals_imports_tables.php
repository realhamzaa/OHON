<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // New tables only. Nothing existing is changed.
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('center_id')->nullable();
            $t->string('name', 150);
            $t->string('code', 50);
            $t->boolean('is_active')->default(true);
            $t->timestampsTz();
            $t->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $t->foreign('center_id')->references('id')->on('centers')->restrictOnDelete();
            $t->unique(['organization_id', 'code']);
        });

        Schema::create('warehouse_users', function (Blueprint $t) {
            $t->uuid('warehouse_id');
            $t->unsignedBigInteger('user_id');
            $t->primary(['warehouse_id', 'user_id']);
            $t->foreign('warehouse_id')->references('id')->on('warehouses')->cascadeOnDelete();
        });

        Schema::create('stock_items', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('aid_type_id')->nullable();
            $t->string('name', 150);
            $t->string('code', 50);
            $t->string('unit', 30)->default('unit');
            $t->decimal('low_stock_threshold', 12, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestampsTz();
            $t->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $t->foreign('aid_type_id')->references('id')->on('aid_types')->restrictOnDelete();
            $t->unique(['organization_id', 'code']);
        });

        Schema::create('stock_batches', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('warehouse_id');
            $t->uuid('stock_item_id');
            $t->string('batch_no', 60);
            $t->date('expires_on')->nullable();
            $t->decimal('quantity', 12, 2)->default(0);
            $t->string('status', 12)->default('ok'); // ok | damaged | expired
            $t->timestampsTz();
            $t->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $t->foreign('warehouse_id')->references('id')->on('warehouses')->restrictOnDelete();
            $t->foreign('stock_item_id')->references('id')->on('stock_items')->restrictOnDelete();
            $t->unique(['warehouse_id', 'stock_item_id', 'batch_no']);
        });

        Schema::create('stock_movements', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('warehouse_id');
            $t->uuid('stock_item_id');
            $t->uuid('batch_id');
            $t->string('type', 20); // receipt issue transfer_in transfer_out adjustment damaged expired
            $t->decimal('quantity', 12, 2); // signed
            $t->text('reason')->nullable();
            $t->string('reference_type', 40)->nullable();
            $t->string('reference_id', 60)->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestampTz('created_at')->useCurrent();
            $t->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $t->foreign('batch_id')->references('id')->on('stock_batches')->restrictOnDelete();
            $t->index(['organization_id', 'created_at']);
        });

        Schema::create('stock_reservations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('campaign_id');
            $t->uuid('stock_item_id');
            $t->uuid('warehouse_id');
            $t->decimal('quantity', 12, 2);
            $t->string('status', 10)->default('active'); // active | released
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestampsTz();
            $t->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $t->foreign('campaign_id')->references('id')->on('campaigns')->restrictOnDelete();
            $t->foreign('stock_item_id')->references('id')->on('stock_items')->restrictOnDelete();
            $t->foreign('warehouse_id')->references('id')->on('warehouses')->restrictOnDelete();
        });

        Schema::create('approval_flows', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('type', 40);
            $t->unsignedSmallInteger('step_no');
            $t->string('permission', 80);
            $t->timestampsTz();
            $t->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $t->unique(['organization_id', 'type', 'step_no']);
        });

        Schema::create('approval_requests', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('type', 40);
            $t->string('subject_type', 40)->nullable();
            $t->string('subject_id', 60)->nullable();
            $t->json('payload')->nullable();
            $t->text('reason')->nullable();
            $t->string('status', 12)->default('pending'); // pending approved rejected
            $t->unsignedSmallInteger('current_step')->default(1);
            $t->unsignedBigInteger('requested_by')->nullable();
            $t->timestampTz('decided_at')->nullable();
            $t->timestampsTz();
            $t->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $t->index(['organization_id', 'status']);
        });

        Schema::create('approval_decisions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('approval_request_id');
            $t->unsignedSmallInteger('step_no');
            $t->unsignedBigInteger('user_id');
            $t->string('decision', 10);
            $t->text('reason')->nullable();
            $t->timestampTz('created_at')->useCurrent();
            $t->foreign('approval_request_id')->references('id')->on('approval_requests')->restrictOnDelete();
        });

        Schema::create('saved_lists', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('name', 200);
            $t->string('source', 100)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestampsTz();
            $t->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
        });

        Schema::create('saved_list_versions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('saved_list_id');
            $t->unsignedInteger('version_no');
            $t->string('status', 10)->default('draft'); // draft pending approved
            $t->string('original_file_name')->nullable();
            $t->string('original_file_path')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestampTz('approved_at')->nullable();
            $t->timestampsTz();
            $t->foreign('saved_list_id')->references('id')->on('saved_lists')->restrictOnDelete();
            $t->unique(['saved_list_id', 'version_no']);
        });

        Schema::create('saved_list_members', function (Blueprint $t) {
            $t->uuid('version_id');
            $t->uuid('beneficiary_id');
            $t->primary(['version_id', 'beneficiary_id']);
            $t->foreign('version_id')->references('id')->on('saved_list_versions')->restrictOnDelete();
            $t->foreign('beneficiary_id')->references('id')->on('beneficiaries')->restrictOnDelete();
        });

        Schema::create('import_batches', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('type', 20); // beneficiaries | list
            $t->string('file_name');
            $t->string('file_path');
            $t->string('status', 12)->default('preview'); // preview confirmed cancelled
            $t->uuid('saved_list_id')->nullable();
            $t->json('counts')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestampTz('confirmed_at')->nullable();
            $t->timestampsTz();
            $t->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
        });

        Schema::create('import_rows', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('import_batch_id');
            $t->unsignedInteger('line');
            $t->string('national_id', 40)->nullable();
            $t->json('data')->nullable();
            $t->string('status', 20); // new exists_same exists_diff duplicate_in_file invalid matched unmatched
            $t->json('diff')->nullable();
            $t->text('message')->nullable();
            $t->boolean('apply_update')->default(false);
            $t->string('result', 20)->nullable();
            $t->foreign('import_batch_id')->references('id')->on('import_batches')->restrictOnDelete();
            $t->index('import_batch_id');
        });

        Schema::create('ohon_notifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->unsignedBigInteger('user_id');
            $t->string('type', 40);
            $t->string('title', 200);
            $t->text('body')->nullable();
            $t->string('url')->nullable();
            $t->timestampTz('read_at')->nullable();
            $t->timestampTz('created_at')->useCurrent();
            $t->index(['user_id', 'read_at']);
        });

        Schema::create('user_preferences', function (Blueprint $t) {
            $t->unsignedBigInteger('user_id');
            $t->string('key', 60);
            $t->json('value')->nullable();
            $t->primary(['user_id', 'key']);
        });
    }
};
