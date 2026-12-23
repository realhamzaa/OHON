<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('operation_incidents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('beneficiary_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUuid('household_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUuid('campaign_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUuid('center_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('title',200);
            $table->text('description');
            $table->string('category',24);
            $table->string('priority',12);
            $table->string('status',16)->default('new');
            $table->text('resolution')->nullable();
            $table->string('attachment')->nullable();
            $table->timestampsTz();
            $table->index(['organization_id','status','created_at']);
            $table->index(['organization_id','center_id','created_at']);
        });
        Schema::create('operation_incident_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('incident_id')->constrained('operation_incidents')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action',20);
            $table->json('changes')->nullable();
            $table->text('internal_note')->nullable();
            $table->timestampTz('created_at');
            $table->index(['incident_id','created_at']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('operation_incident_events');
        Schema::dropIfExists('operation_incidents');
    }
};
