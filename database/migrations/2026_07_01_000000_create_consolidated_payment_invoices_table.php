<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consolidated_payment_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_package_detail_id')->constrained()->cascadeOnDelete();
            $table->string('inv_number')->unique();
            $table->integer('installment_count');
            $table->decimal('amount_paid', 10, 2);
            $table->string('payment_method')->nullable();
            $table->string('reference_number')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consolidated_payment_invoices');
    }
};
