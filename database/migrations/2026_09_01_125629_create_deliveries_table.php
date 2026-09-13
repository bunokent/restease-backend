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
            $table->foreignUuid('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('purchase_order_id')->constrained()->cascadeOnDelete();

            $table->string('delivery_person');
            $table->string('proof_of_delivery');
            $table->timestamp('delivered_at');
        });

        Schema::create('delivery_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('delivery_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('item_detail_id')->constrained()->cascadeOnDelete();

            $table->decimal('quantity');
        });

        Schema::create('return_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('delivery_item_id')->constrained()->cascadeOnDelete();

            $table->decimal('quantity');
            $table->string('reason');
            $table->string('resolution')->nullable();
            $table->string('proof_of_refund')->nullable();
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
