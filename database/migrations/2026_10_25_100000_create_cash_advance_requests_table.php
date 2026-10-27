<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cash advance requests — the third cash request type, alongside disbursement
 * and reimbursement.
 *
 * Workflow: pending -> awaiting_release -> form_generated
 *         -> awaiting_signed_form -> completed
 *
 * The table mirrors the other cash request tables so the shared
 * CashRequestController workflow (approval, rejection, return for correction,
 * release details, generated form, signed form, completion) applies unchanged.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('cash_advance_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('advance_number')->unique();
            $table->foreignUuid('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignUuid('reviewed_by')->nullable()->constrained('employees')->nullOnDelete();
            $table->decimal('advance_amount', 15, 2);
            $table->date('required_date');
            $table->string('payment_method');

            $table->enum('status', [
                'pending',
                'approved',
                'awaiting_release',
                'form_generated',
                'awaiting_signed_form',
                'completed',
                'released',
                'returned',
                'rejected',
                'cancelled',
            ])->default('pending');
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();

            $table->text('return_reason')->nullable();
            $table->timestamp('returned_at')->nullable();

            $table->decimal('actual_released_amount', 15, 2)->nullable();
            $table->date('released_at')->nullable();
            $table->string('actual_payment_method')->nullable();
            $table->string('reference_number')->nullable();

            $table->timestamp('form_generated_at')->nullable();
            $table->foreignUuid('form_generated_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->timestamp('awaiting_signature_at')->nullable();
            $table->timestamp('signed_at')->nullable();

            $table->timestamp('completed_at')->nullable();
            $table->foreignUuid('completed_by')->nullable()
                ->constrained('employees')->nullOnDelete();

            $table->enum('payment_status', ['ongoing', 'paid'])->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('payment_status');
            $table->index('employee_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cash_advance_requests');
    }
};
