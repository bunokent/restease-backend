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
        Schema::create('item_inventory_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('item_detail_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('purchase_order_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUuid('return_slip_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUuid('delivery_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUuid('request_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUuid('funeral_case_id')->nullable()->constrained()->nullOnDelete();

            $table->decimal('quantity_change');
            $table->string('type');
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('casket_inventory_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('casket_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('delivery_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUuid('return_slip_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('manufactured_casket_id')->nullable()->constrained('manufactured_caskets')->cascadeOnDelete();

            $table->decimal('quantity_change');
            $table->string('type');
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('stock_allocations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('item_detail_id')->constrained()->cascadeOnDelete();
            $table->foreignId('request_item_id')->constrained()->cascadeOnDelete();

            $table->decimal('quantity')->default(0);
            $table->string('status')->default('pending');
        });

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_allocations');
        Schema::dropIfExists('item_inventory_logs');
        Schema::dropIfExists('casket_inventory_logs');
    }
};
