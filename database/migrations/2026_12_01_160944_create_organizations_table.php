
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->string('name', 150);
            $table->string('slug', 100)->unique();

            $table->string('logo_path')->nullable();

            $table->string('default_language', 5)->default('ar');
            $table->char('currency', 3)->default('ILS');
            $table->string('timezone', 60)->default('Asia/Gaza');

            $table->boolean('is_active')->default(true);

            $table->timestampsTz();
            $table->softDeletesTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organizations');
    }
};
