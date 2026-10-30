<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Update trail for purchase orders.
 *
 * Entries start when a purchase order is submitted for review (pending) and
 * then record every admin change: edits made while reviewing, approval,
 * decline and completion. The purchase-order details page renders this as a
 * timeline.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('purchase_order_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->foreignUuid('edited_by')->nullable()->constrained('employees')->nullOnDelete();

            // submitted | updated | approved | declined | completed
            $table->string('action', 30)->default('updated');
            $table->string('status', 30)->nullable();
            // List of { field, label, from, to } entries describing the change.
            $table->json('changes')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['purchase_order_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_order_updates');
    }
};
