<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('import_rows', function (Blueprint $table) {
            $table->string('source_sheet', 40)->nullable();
            $table->unsignedInteger('source_line')->nullable();
            $table->string('serial_number', 80)->nullable();
            $table->text('relationship_issue')->nullable();
            $table->index(['import_batch_id','national_id']);
        });
    }

    public function down(): void
    {
        Schema::table('import_rows', function (Blueprint $table) {
            $table->dropIndex(['import_batch_id','national_id']);
            $table->dropColumn(['source_sheet','source_line','serial_number','relationship_issue']);
        });
    }
};
