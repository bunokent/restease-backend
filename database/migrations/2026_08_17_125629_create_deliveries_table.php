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
        Schema::create('deliveries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('received_by')->constrained('employees')->cascadeOnDelete();
            $table->foreignUuid('purchase_order_id')->constrained()->cascadeOnDelete();

            $table->string('delivery_person');
            $table->string('delivery_number')->unique();
            $table->timestamp('delivered_at');
        });

        Schema::create('delivery_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('delivery_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_item_id')->constrained()->cascadeOnDelete();

            $table->decimal('quantity');
            $table->decimal('quantity_returned')->default(0);
        });

        Schema::create('return_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('delivery_item_id')->constrained()->cascadeOnDelete();

            $table->decimal('quantity');
            $table->string('reason');
            $table->string('resolution')->nullable();
            $table->string('receipt_number')->nullable();
            $table->decimal('refund_amount')->nullable();
            $table->foreignUuid('delivery_replacement_id')->nullable()->constrained('deliveries')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('return_items');
        Schema::dropIfExists('delivery_items');
        Schema::dropIfExists('deliveries');
    }
};
