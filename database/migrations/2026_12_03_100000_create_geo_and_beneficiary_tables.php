<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('areas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('parent_id')->nullable();
            $table->string('level', 50); // governorate, city, camp, neighborhood, community, or custom
            $table->string('name', 150);
            $table->string('code', 50);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->unique(['organization_id', 'code']);
            $table->index(['organization_id', 'parent_id']);
        });

        // Self-referencing FK must be added after the table (and its primary key) exist.
        Schema::table('areas', function (Blueprint $table) {
            $table->foreign('parent_id')->references('id')->on('areas')->restrictOnDelete();
        });

        Schema::create('area_center', function (Blueprint $table) {
            $table->uuid('area_id');
            $table->uuid('center_id');
            $table->boolean('is_default')->default(false);
            $table->primary(['area_id', 'center_id']);

            $table->foreign('area_id')->references('id')->on('areas')->cascadeOnDelete();
            $table->foreign('center_id')->references('id')->on('centers')->cascadeOnDelete();
        });
        DB::statement('CREATE UNIQUE INDEX area_center_one_default ON area_center (area_id) WHERE is_default = true');

        Schema::create('households', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->string('code', 50);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->unique(['organization_id', 'code']);
        });

        Schema::create('beneficiaries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->string('beneficiary_number', 30);
            $table->string('full_name', 200);
            $table->string('national_id', 30); // always a string
            $table->string('phone', 30)->nullable();
            $table->string('gender', 10)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->boolean('is_active')->default(true);
            $table->uuid('override_area_id')->nullable();
            $table->text('override_address_line')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->foreign('override_area_id')->references('id')->on('areas')->nullOnDelete();
            $table->unique(['organization_id', 'national_id']);
            $table->unique(['organization_id', 'beneficiary_number']);
            $table->index(['organization_id', 'full_name']);
        });

        Schema::create('household_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('household_id');
            $table->uuid('beneficiary_id');
            $table->string('relationship', 50)->nullable();
            $table->boolean('is_head')->default(false);
            $table->timestampTz('joined_at');
            $table->timestampTz('left_at')->nullable();
            $table->timestampsTz();

            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->foreign('household_id')->references('id')->on('households')->restrictOnDelete();
            $table->foreign('beneficiary_id')->references('id')->on('beneficiaries')->restrictOnDelete();
            $table->index(['household_id', 'left_at']);
        });
        // A beneficiary has at most one current household; a household has at most one current head.
        DB::statement('CREATE UNIQUE INDEX household_members_one_current ON household_members (beneficiary_id) WHERE left_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX household_members_one_head ON household_members (household_id) WHERE left_at IS NULL AND is_head = true');

        Schema::create('household_addresses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('household_id');
            $table->uuid('area_id')->nullable();
            $table->text('address_line')->nullable();
            $table->timestampTz('valid_from');
            $table->timestampTz('valid_to')->nullable();
            $table->timestampsTz();

            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->foreign('household_id')->references('id')->on('households')->restrictOnDelete();
            $table->foreign('area_id')->references('id')->on('areas')->nullOnDelete();
        });
        DB::statement('CREATE UNIQUE INDEX household_addresses_one_current ON household_addresses (household_id) WHERE valid_to IS NULL');

        Schema::create('beneficiary_histories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->uuid('beneficiary_id');
            $table->unsignedBigInteger('changed_by')->nullable();
            $table->json('old_values');
            $table->timestampTz('created_at')->useCurrent();

            $table->foreign('beneficiary_id')->references('id')->on('beneficiaries')->restrictOnDelete();
            $table->index(['beneficiary_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('beneficiary_histories');
        Schema::dropIfExists('household_addresses');
        Schema::dropIfExists('household_members');
        Schema::dropIfExists('beneficiaries');
        Schema::dropIfExists('households');
        Schema::dropIfExists('area_center');
        Schema::dropIfExists('areas');
    }
};
