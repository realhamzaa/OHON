<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('collection_forms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 200);
            $table->string('title_en', 200)->nullable();
            $table->text('description')->nullable();
            $table->text('description_en')->nullable();
            $table->string('status', 16)->default('draft');
            $table->boolean('anonymous')->default(false);
            $table->unsignedInteger('revision')->default(1);
            $table->json('fields');
            $table->timestampsTz();
            $table->index(['organization_id','status','created_at']);
        });
        Schema::create('collection_submissions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('form_id')->constrained('collection_forms')->restrictOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('revision');
            $table->json('fields');
            $table->json('answers');
            $table->string('status', 12)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('review_note')->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampsTz();
            $table->index(['form_id','status','created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_submissions');
        Schema::dropIfExists('collection_forms');
    }
};
