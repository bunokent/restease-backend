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
        Schema::create('cash_reimbursement_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reimbursement_number')->unique();
            $table->foreignUuid('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignUuid('reviewed_by')->nullable()->constrained('employees')->nullOnDelete();

            $table->date('expense_date');
            $table->string('expense_category');
            $table->text('expense_description');
            $table->text('business_justification');
            $table->decimal('reimbursement_amount', 15, 2);
            $table->string('payment_method');

            $table->text('receipt_path')->nullable();
            $table->text('receipt_url')->nullable();

            $table->enum('status', ['pending', 'approved', 'rejected', 'paid', 'cancelled'])->default('pending');
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();

            $table->decimal('actual_reimbursed_amount', 15, 2)->nullable();
            $table->date('paid_at')->nullable();
            $table->string('payment_reference_number')->nullable();

            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('employee_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cash_reimbursement_requests');
    }
};
