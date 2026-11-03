<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('cash_disbursement_requests', function (Blueprint $table) {
            // Set when the disbursement was raised automatically from a
            // purchase order; the order's approval decision drives this
            // request's status.
            $table->foreignUuid('purchase_order_id')
                ->nullable()
                ->after('payroll_period_id')
                ->constrained('purchase_orders')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cash_disbursement_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('purchase_order_id');
        });
    }
};
