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
        Schema::create('payment_purchase', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->decimal('amount_paid', 15, 2);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('shipping_cost', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->string('payment_method'); // cash, cheque
            $table->string('reference_number')->nullable();
            $table->string('receipt_number')->nullable();
            $table->text('receipt_file')->nullable();
            $table->text('receipt_url')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('check_number')->nullable();
            $table->date('check_date')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignUuid('recorded_by')->nullable()->constrained('employees')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        // The itemised breakdown of a pay-on-purchase payment: which purchase
        // items it covers, how many, and at what unit cost.
        Schema::create('purchase_payment_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('payment_purchase_id')->constrained('payment_purchase')->cascadeOnDelete();
            $table->foreignId('purchase_item_id')->constrained('purchase_items')->cascadeOnDelete();

            $table->decimal('quantity');
            $table->decimal('unit_cost', 15, 2);
            $table->decimal('total', 15, 2);

            $table->timestamp('created_at')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_payment_lines');
        Schema::dropIfExists('payment_purchase');
    }
};
