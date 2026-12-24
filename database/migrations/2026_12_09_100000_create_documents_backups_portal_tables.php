<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_sequences', function (Blueprint $t) {
            $t->id();
            $t->uuid('organization_id');
            $t->string('type', 8);
            $t->unsignedSmallInteger('year');
            $t->unsignedBigInteger('last_value')->default(0); // only ever grows: a number is never reused
            $t->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $t->unique(['organization_id', 'type', 'year']);
        });

        Schema::create('documents', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('type', 8);
            $t->string('number', 40);
            $t->unsignedSmallInteger('year');
            $t->unsignedBigInteger('seq');
            $t->string('title', 250);
            $t->string('status', 20)->default('issued'); // issued | cancelled | replaced
            $t->unsignedBigInteger('issued_by')->nullable();
            $t->timestampTz('issued_at');
            $t->string('content_path', 300); // original stored copy (never edited)
            $t->char('sha256', 64);
            $t->char('signature', 64);
            $t->uuid('replaces_id')->nullable();
            $t->uuid('replaced_by_id')->nullable();
            $t->timestampTz('cancelled_at')->nullable();
            $t->unsignedBigInteger('cancelled_by')->nullable();
            $t->string('cancel_reason', 500)->nullable();
            $t->json('meta')->nullable();
            $t->timestampsTz();
            $t->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $t->unique(['organization_id', 'number']);
            $t->index('number');
        });

        Schema::create('backups', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('kind', 20); // daily | manual | pre_restore | imported
            $t->string('status', 20)->default('running'); // running | ok | failed
            $t->string('file_name', 200)->nullable();
            $t->unsignedBigInteger('size_bytes')->nullable();
            $t->char('sha256', 64)->nullable();
            $t->string('driver', 20)->nullable();
            $t->text('error')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestampTz('started_at')->nullable();
            $t->timestampTz('finished_at')->nullable();
            $t->timestampTz('verified_at')->nullable();
            $t->timestampsTz();
        });

        Schema::create('portal_requests', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('tracking_code', 20)->unique();
            $t->string('type', 20); // register | update
            $t->string('national_id', 30);
            $t->string('full_name', 200);
            $t->string('phone', 30)->nullable();
            $t->string('gender', 10)->nullable();
            $t->date('date_of_birth')->nullable();
            $t->uuid('city_id')->nullable();
            $t->uuid('neighborhood_id')->nullable();
            $t->string('address_line', 500)->nullable();
            $t->text('note')->nullable();
            $t->string('status', 20)->default('pending'); // pending | approved | rejected
            $t->string('source', 10)->default('portal'); // portal | lan
            $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->timestampTz('reviewed_at')->nullable();
            $t->string('review_note', 500)->nullable();
            $t->uuid('beneficiary_id')->nullable();
            $t->string('ip', 64)->nullable();
            $t->timestampsTz();
            $t->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $t->index(['organization_id', 'status']);
            $t->index('national_id');
        });

        // Foundation for central <-> center sync: changes are recorded here, nothing reads them yet.
        Schema::create('sync_outbox', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id')->nullable();
            $t->string('node_id', 60);
            $t->string('entity_type', 60);
            $t->string('entity_id', 60);
            $t->string('operation', 20);
            $t->json('payload')->nullable();
            $t->timestampTz('created_at')->useCurrent();
            $t->timestampTz('synced_at')->nullable();
            $t->index(['synced_at', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_outbox');
        Schema::dropIfExists('portal_requests');
        Schema::dropIfExists('backups');
        Schema::dropIfExists('documents');
        Schema::dropIfExists('document_sequences');
    }
};
