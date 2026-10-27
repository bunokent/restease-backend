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
        Schema::create('cash_advance_payslip', function (Blueprint $table) {
            $table->foreignUuid('cash_advance_request_id')->constrained('cash_advance_requests')->cascadeOnDelete();
            $table->foreignUuid('payslip_id')->constrained('payslips')->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->timestamps();

            $table->primary(['cash_advance_request_id', 'payslip_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cash_advance_payslip');
    }
};
