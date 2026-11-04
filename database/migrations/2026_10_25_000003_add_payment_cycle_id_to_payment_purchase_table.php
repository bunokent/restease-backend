<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('payment_purchase', function (Blueprint $table) {
            // A payment now belongs to either a purchase order or a payment cycle.
            $table->uuid('purchase_order_id')->nullable()->change();
            $table->foreignUuid('payment_cycle_id')
                ->nullable()
                ->after('purchase_order_id')
                ->constrained('payment_cycles')
                ->nullOnDelete();
        });

        // At least one of purchase_order_id / payment_cycle_id must be present.
        // SQLite (used by the test suite) cannot ADD CONSTRAINT via ALTER TABLE.
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement(
            'ALTER TABLE payment_purchase ADD CONSTRAINT payment_purchase_reference_check '.
            'CHECK (purchase_order_id IS NOT NULL OR payment_cycle_id IS NOT NULL)'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE payment_purchase DROP CONSTRAINT IF EXISTS payment_purchase_reference_check');
        }

        Schema::table('payment_purchase', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_cycle_id');
            $table->uuid('purchase_order_id')->nullable(false)->change();
        });
    }
};
