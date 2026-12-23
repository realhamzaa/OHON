<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', fn (Blueprint $table) => $table->json('reference_prefixes')->nullable());
        Schema::table('organizations', fn (Blueprint $table) => $table->json('geographic_levels')->nullable());
        Schema::create('reference_sequences', function (Blueprint $table) {
            $table->foreignUuid('organization_id')->constrained()->restrictOnDelete();
            $table->string('kind', 30);
            $table->unsignedBigInteger('last')->default(0);
            $table->primary(['organization_id', 'kind']);
        });
        Schema::table('aid_types', function (Blueprint $table) {
            $table->string('name_en', 150)->nullable();
            $table->text('description')->nullable();
            $table->string('category', 120)->nullable();
        });
        foreach (['distribution_receipts', 'stock_movements'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('public_reference', 50)->nullable();
                $table->unique(['organization_id', 'public_reference']);
            });
        }
        // Legacy receipt links, documents and request keys continue to use their original IDs.
        DB::table('distribution_receipts')->select('id')->orderBy('id')->chunkById(500, function ($receipts) {
            static $number = 0;
            foreach ($receipts as $receipt) {
                DB::table('distribution_receipts')->where('id', $receipt->id)
                    ->update(['public_reference' => sprintf('DLV-L-%07d', ++$number)]);
            }
        });
        Schema::table('stock_movements', fn (Blueprint $table) => $table->date('received_on')->nullable());
        Schema::table('stock_batches', function (Blueprint $table) {
            $table->string('supplier_lot', 60)->nullable();
            $table->date('produced_on')->nullable();
            $table->date('received_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', fn (Blueprint $table) => $table->dropColumn('received_on'));
        Schema::table('stock_batches', fn (Blueprint $table) => $table->dropColumn(['produced_on', 'received_on', 'supplier_lot']));
        foreach (['stock_movements', 'distribution_receipts'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropUnique(['organization_id', 'public_reference']);
                $table->dropColumn('public_reference');
            });
        }
        Schema::table('aid_types', fn (Blueprint $table) => $table->dropColumn(['name_en', 'description', 'category']));
        Schema::dropIfExists('reference_sequences');
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn(['reference_prefixes', 'geographic_levels']));
    }
};
