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
        Schema::create('cash_disbursement_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('request_number')->unique();
            $table->foreignUuid('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignUuid('reviewed_by')->nullable()->constrained('employees')->nullOnDelete();

            $table->string('purpose');
            $table->string('expense_category');
            $table->decimal('requested_amount', 15, 2);
            // Remaining unspent amount — reduced as payments are recorded.
            $table->decimal('balance', 15, 2)->default(0);
            $table->date('required_disbursement_date');
            $table->string('payment_method');

            $table->text('supporting_document_path')->nullable();
            $table->text('supporting_document_url')->nullable();

            $table->enum('status', ['pending', 'approved', 'rejected', 'disbursed', 'cancelled'])->default('pending');
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();

            $table->decimal('actual_disbursed_amount', 15, 2)->nullable();
            $table->date('disbursed_at')->nullable();
            $table->string('actual_payment_method')->nullable();
            $table->string('reference_number')->nullable();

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
        Schema::dropIfExists('cash_disbursement_requests');
    }
};
