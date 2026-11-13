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
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('supplier_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('approved_by')->nullable()->constrained('employees')->cascadeOnDelete();
            $table->foreignUuid('prepared_by')->constrained('employees')->cascadeOnDelete();
            $table->foreignUuid('declined_by')->nullable()->constrained('employees')->cascadeOnDelete();

            $table->string('po_number')->unique();
            $table->decimal('sub_total', 15, 2);
            $table->decimal('total', 15, 2);
            $table->decimal('tax_percentage', 5, 2);
            $table->decimal('tax_amount', 15, 2);
            $table->decimal('shipping_charge', 15, 2)->default(0);
            $table->string('payment_method');
            // Payment terms: 'on_purchase' (Pay on Purchase) or 'net_15' (Net 15)
            $table->string('payment_terms')->nullable();
            $table->decimal('remaining_balance', 15, 2)->default(0);
            // Order lifecycle: pending -> approved -> completed (declined when
            // rejected, cancelled when voided by the custodian before any
            // delivery). An approved order is payable; the amount payable is
            // driven by what has actually been delivered, not by the status.
            $table->string('status')->default('pending');
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('remarks')->nullable();
            $table->text('declined_reason')->nullable();
            // Why the custodian cancelled the order. Only meaningful when the
            // status is 'cancelled'.
            $table->text('cancel_reason')->nullable();

            $table->date('needed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('purchase_items', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('item_detail_id')->constrained()->cascadeOnDelete();

            $table->decimal('quantity');
            $table->decimal('unit_price', 15, 2);
            $table->decimal('total', 15, 2);
            $table->string('status')->default('pending');
            $table->string('declined_reason')->nullable();
            // Cumulative quantity received through *inbound* deliveries only.
            // Pay-on-purchase payments and delivery "remaining" are based on this
            // (return / replacement deliveries never move it).
            $table->decimal('number_of_deliveries')->default(0);
            // How the line was finally settled: null until closed, then
            // 'complete' (fully delivered) or 'short' (closed with a shortfall).
            $table->string('fulfillment_status')->nullable();

            $table->unique(['purchase_order_id', 'item_detail_id']);
        });

        Schema::create('purchase_request_items', function (Blueprint $table) {
            $table->foreignId('purchase_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('request_item_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity');
            // How much of this allocation was actually supplied, captured once
            // the purchase line is closed (see fulfillment_status). Kept
            // separate from request_items.quantity_received, which the transport
            // dispatch flow owns.
            $table->decimal('quantity_received')->default(0);

            $table->primary(['purchase_item_id', 'request_item_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_items');
        Schema::dropIfExists('purchase_request_items');
        Schema::dropIfExists('purchase_orders');
    }
};
