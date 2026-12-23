<?php

use App\Modules\Imports\Services\IdentityMatch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach ($this->expressions() as $key => $expression) {
            DB::statement("CREATE INDEX import_match_{$key} ON beneficiaries (organization_id, {$expression}) WHERE deleted_at IS NULL");
        }
    }

    public function down(): void
    {
        foreach (array_keys($this->expressions()) as $key) {
            DB::statement("DROP INDEX import_match_{$key}");
        }
    }

    private function expressions(): array
    {
        return ['birth'=>'date_of_birth','phone'=>'phone','name'=>IdentityMatch::nameExpression('full_name'),
            'name_ar'=>IdentityMatch::nameExpression('full_name_ar'),'name_en'=>IdentityMatch::nameExpression('full_name_en')];
    }
};
