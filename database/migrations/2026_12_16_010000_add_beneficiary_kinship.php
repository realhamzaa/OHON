<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('beneficiaries', fn (Blueprint $table) => $table->string('marital_status', 16)->nullable());
        Schema::create('beneficiary_kinships', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('beneficiary_id')->constrained('beneficiaries')->restrictOnDelete();
            $table->foreignUuid('relative_id')->constrained('beneficiaries')->restrictOnDelete();
            $table->string('kind', 8);
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->timestampTz('created_at');
            $table->unique(['organization_id', 'beneficiary_id', 'kind'], 'kinship_unique_role');
            $table->index(['organization_id', 'relative_id', 'kind'], 'kinship_reverse');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('beneficiary_kinships');
        Schema::table('beneficiaries', fn (Blueprint $table) => $table->dropColumn('marital_status'));
    }
};
