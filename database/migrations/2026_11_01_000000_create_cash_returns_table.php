<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cash returns: unused cash from a disbursement handed back by the requester.
 *
 * Each return draws the linked disbursement's balance down, so the balance
 * always reflects the cash still in hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_returns', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('cash_disbursement_request_id')
                ->constrained('cash_disbursement_requests')
                ->cascadeOnDelete();

            $table->string('return_number')->unique();
            $table->decimal('amount', 15, 2);

            // Who returned the cash and the admin who received it.
            $table->foreignUuid('returned_by')->nullable()->constrained('employees')->nullOnDelete();
            $table->foreignUuid('received_by')->nullable()->constrained('employees')->nullOnDelete();

            // issued -> received. The custodian issues the return; the admin
            // marks it received, stamping `received_by` and `returned_at`.
            $table->string('status')->default('issued');
            $table->date('issued_date');
            $table->date('returned_at')->nullable();
            $table->text('remarks')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_returns');
    }
};
