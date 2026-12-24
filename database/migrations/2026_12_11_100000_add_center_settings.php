<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('centers', function (Blueprint $table) {
            $table->string('operating_hours', 200)->nullable();
            $table->text('notes')->nullable();
        });
    }

    public function down(): void
    {
        // Additive only: columns are kept.
    }
};
