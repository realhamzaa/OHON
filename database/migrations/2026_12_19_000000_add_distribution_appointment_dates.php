<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('household_residents', function (Blueprint $table) {
            $table->string('name_ar', 200)->nullable();
            $table->string('name_en', 200)->nullable();
        });
        Schema::table('distribution_assignments', function (Blueprint $table) {
            $table->date('scheduled_on')->nullable();
            $table->index(['campaign_id', 'center_id', 'scheduled_on'], 'distribution_campaign_center_date');
        });
    }

    public function down(): void
    {
        Schema::table('distribution_assignments', function (Blueprint $table) {
            $table->dropIndex('distribution_campaign_center_date');
            $table->dropColumn('scheduled_on');
        });
        Schema::table('household_residents', fn (Blueprint $table) => $table->dropColumn(['name_ar', 'name_en']));
    }
};
