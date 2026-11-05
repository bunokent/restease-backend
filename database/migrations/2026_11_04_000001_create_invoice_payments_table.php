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
        Schema::create('invoice_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignUuid('recorded_by')->nullable()->constrained('employees')->cascadeOnDelete();
            $table->decimal('amount_paid', 15, 2);
            $table->string('reference_number')->nullable();
            $table->text('receipt_file')->nullable();
            $table->text('receipt_url')->nullable();
            $table->string('receipt_file_name')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('paid_at');
            $table->timestamp('created_at')->useCurrent();

            $table->index('invoice_id');
            $table->index('paid_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoice_payments');
    }
};
