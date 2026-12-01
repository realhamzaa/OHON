
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('centers', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('organization_id');

            $table->string('name', 150);
            $table->string('code', 50);

            $table->text('address')->nullable();
            $table->string('phone', 30)->nullable();

            $table->boolean('is_active')->default(true);

            $table->timestampsTz();
            $table->softDeletesTz();

            $table->foreign('organization_id')
                ->references('id')
                ->on('organizations')
                ->restrictOnDelete();

            $table->unique(
                ['organization_id', 'code'],
                'centers_organization_code_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('centers');
    }
};
