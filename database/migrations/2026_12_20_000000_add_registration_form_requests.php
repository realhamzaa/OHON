<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collection_forms', function (Blueprint $table) {
            $table->string('kind', 30)->default('general');
        });
        Schema::table('portal_requests', function (Blueprint $table) {
            $table->foreignUuid('form_id')->nullable()->constrained('collection_forms')->restrictOnDelete();
            $table->json('registration_data')->nullable();
            $table->json('registration_baseline')->nullable();
            $table->string('baseline_digest', 64)->nullable();
            $table->timestampTz('verified_at')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('collection_forms')->where('kind','beneficiary_registration')->exists()
            || DB::table('portal_requests')->whereNotNull('form_id')->exists()) {
            throw new RuntimeException('Export and preserve registration forms and requests before rolling back their schema.');
        }
        Schema::table('portal_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('form_id');
            $table->dropColumn(['registration_data', 'registration_baseline', 'baseline_digest', 'verified_at']);
        });
        Schema::table('collection_forms', fn (Blueprint $table) => $table->dropColumn('kind'));
    }
};
