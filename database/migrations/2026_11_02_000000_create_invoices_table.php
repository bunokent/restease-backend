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
        Schema::create('invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();

            // The invoice number is entered by the custodian and must be unique
            // per supplier — two different suppliers may reuse the same number.
            $table->string('invoice_number');
            $table->foreignUuid('supplier_id')->nullable()->constrained('suppliers')->cascadeOnDelete();

            // An invoice is raised against exactly one delivery, which in turn
            // belongs to a purchase order. Both links are kept for easy querying.
            $table->foreignUuid('delivery_id')->constrained('deliveries')->cascadeOnDelete();
            $table->foreignUuid('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();

            // Who recorded the invoice and the uploaded copy of it.
            $table->foreignUuid('recorded_by')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('invoice_file')->nullable();
            $table->string('invoice_file_url')->nullable();
            $table->string('invoice_file_name')->nullable();

            $table->decimal('sub_total', 15, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('shipping_cost', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->decimal('remaining_balance', 15, 2)->default(0);

            // Invoices are grouped into supplier payment batches (nullable until
            // the invoice falls inside an open batch window).
            $table->foreignUuid('payment_batch_id')
                ->nullable()
                ->constrained('payment_batches')
                ->nullOnDelete();

            // pending -> ongoing -> paid
            $table->string('payment_status')->default('pending');
            $table->timestamp('paid_at')->nullable();

            // When the invoice was issued — mirrors its delivery's delivered_at.
            // Batch windows and interest are based on this, not on delivery date.
            $table->timestamp('issued_at')->useCurrent();

            $table->unique(['supplier_id', 'invoice_number']);
            $table->index('payment_status');
            $table->index('delivery_id');
            $table->index('payment_batch_id');
            $table->index('issued_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
