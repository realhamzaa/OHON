<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('distribution_receipts', function (Blueprint $table) {
            $table->timestampTz('cancelled_at')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->index(['organization_id', 'campaign_id', 'created_at'], 'distribution_receipts_campaign_history');
        });
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->index(['organization_id', 'reference_type', 'reference_id'], 'stock_movements_reference');
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropIndex('stock_movements_reference');
        });
        Schema::table('distribution_receipts', function (Blueprint $table) {
            $table->dropIndex('distribution_receipts_campaign_history');
            $table->dropColumn(['cancelled_at', 'cancelled_by', 'cancel_reason']);
        });
    }
};
