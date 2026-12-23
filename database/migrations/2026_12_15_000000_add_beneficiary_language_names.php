<?php

use App\Modules\Beneficiaries\Services\BeneficiaryNames;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('beneficiaries', function (Blueprint $table) {
            $table->string('full_name_ar', 200)->nullable();
            $table->string('full_name_en', 200)->nullable();
        });

        DB::table('beneficiaries')->select('id', 'full_name')->chunkById(1000, function ($rows) {
            $ids = ['full_name_ar' => [], 'full_name_en' => []];
            foreach ($rows as $row) {
                $field = BeneficiaryNames::legacyField($row->full_name);
                if ($field !== null) {
                    $ids[$field][] = $row->id;
                }
            }
            foreach ($ids as $field => $group) {
                if ($group !== []) {
                    DB::table('beneficiaries')->whereIn('id', $group)->update([$field => DB::raw('full_name')]);
                }
            }
        });

        $collation = DB::getDriverName() === 'pgsql' ? ' COLLATE "C"' : ' COLLATE NOCASE';
        DB::statement("CREATE INDEX registry_name_ar_prefix ON beneficiaries (organization_id, lower(full_name_ar){$collation}, beneficiary_number) WHERE deleted_at IS NULL");
        DB::statement("CREATE INDEX registry_name_en_prefix ON beneficiaries (organization_id, lower(full_name_en){$collation}, beneficiary_number) WHERE deleted_at IS NULL");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX registry_name_ar_prefix');
        DB::statement('DROP INDEX registry_name_en_prefix');
        Schema::table('beneficiaries', fn (Blueprint $table) => $table->dropColumn(['full_name_ar', 'full_name_en']));
    }
};
