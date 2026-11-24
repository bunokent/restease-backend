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
            // A payment now belongs to either a purchase order (pay on purchase)
            // or a payment batch (net_15 invoices).
            $table->uuid('purchase_order_id')->nullable()->change();
            $table->foreignUuid('payment_batch_id')
                ->nullable()
                ->after('purchase_order_id')
                ->constrained('payment_batches')
                ->nullOnDelete();
        });

        // At least one of purchase_order_id / payment_batch_id must be present.
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement(
                'ALTER TABLE payment_purchase ADD CONSTRAINT payment_purchase_reference_check '.
                'CHECK (purchase_order_id IS NOT NULL OR payment_batch_id IS NOT NULL)'
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE payment_purchase DROP CONSTRAINT IF EXISTS payment_purchase_reference_check');
        }

        Schema::table('payment_purchase', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_batch_id');
            $table->uuid('purchase_order_id')->nullable(false)->change();
        });
    }
};
