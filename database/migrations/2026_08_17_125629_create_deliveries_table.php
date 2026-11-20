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
            // `type` distinguishes inbound vs return deliveries.
            $table->string('type')->default('inbound');
            // `delivery_source` distinguishes supplier vs in-house deliveries.
            $table->string('delivery_source')->default('supplier');
            // Selected rider employee for in-house deliveries.
            $table->foreignUuid('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('delivery_person')->nullable();
            $table->string('delivery_number')->nullable()->unique();
            $table->timestamp('delivered_at');
        });

        Schema::create('delivery_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('delivery_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_item_id')->constrained()->cascadeOnDelete();

            $table->decimal('quantity');
            $table->decimal('quantity_returned')->default(0);
            // Warranty period granted for this delivered line, counted from
            // the delivery's `delivered_at` (days/weeks/months/years).
            $table->unsignedInteger('warranty')->nullable();
            $table->string('warranty_unit')->nullable();
        });

        Schema::create('return_slips', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('delivery_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('prepared_by_id')->constrained('employees')->cascadeOnDelete();

            $table->string('return_number')->unique();
            $table->text('note')->nullable();
            $table->timestamp('returned_at');
        });

        Schema::create('return_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('return_slip_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('delivery_item_id')->constrained()->cascadeOnDelete();

            $table->decimal('quantity');
            $table->string('reason');
            $table->string('resolution');
            $table->string('resolution_status')->default('on_process');
            $table->string('receipt_number')->nullable();
            // Uploaded refund receipt (proof of the refund), stored on the
            // public disk.
            $table->string('receipt_file')->nullable();
            $table->text('receipt_url')->nullable();
            $table->string('receipt_file_name')->nullable();
            $table->decimal('refunded_amount')->nullable();
            $table->timestamp('refunded_at')->nullable();
        });

        Schema::create('delivery_return_item', function (Blueprint $table) {
            $table->foreignUuid('delivery_item_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('return_item_id')->constrained()->cascadeOnDelete();

            $table->primary(['delivery_item_id', 'return_item_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('delivery_return_item');
        Schema::dropIfExists('return_items');
        Schema::dropIfExists('return_slips');
        Schema::dropIfExists('delivery_items');
        Schema::dropIfExists('deliveries');
    }
};
