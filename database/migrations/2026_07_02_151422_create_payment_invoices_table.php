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
        Schema::create('payment_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_package_detail_id')->constrained()->cascadeOnDelete();
            $table->foreignId('consolidated_payment_invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->string('inv_number')->unique();
            $table->integer('installment_number');
            $table->decimal('amount_due', 10, 2);
            $table->decimal('amount_paid', 10, 2)->default(0);

            $table->enum('status', ['pending', 'paid', 'overdue', 'cancelled'])->default('pending');
            $table->boolean('is_historical')->default(false);
            $table->enum('payment_method', ['cash', 'gcash', 'card', 'bank_transfer', 'check'])->nullable();

            // GCash / Bank Transfer
            $table->string('account_name')->nullable();
            $table->string('reference_number')->nullable();

            // Bank Transfer / Check
            $table->string('bank_name')->nullable();

            // Card
            $table->string('card_type')->nullable();

            // Check
            $table->string('check_number')->nullable();
            $table->date('check_date')->nullable();

            $table->text('notes')->nullable();

            $table->timestamp('paid_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_invoices');
    }
};
