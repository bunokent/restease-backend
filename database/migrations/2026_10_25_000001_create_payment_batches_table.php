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
        Schema::create('payment_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('supplier_id')->constrained('suppliers')->cascadeOnDelete();

            $table->string('code')->index();                // BAT-2026-01-21_2026-02-05
            $table->date('start_date');                     // e.g. 2026-01-21
            $table->date('end_date');                       // e.g. 2026-02-05  (cutoff AND due date)
            $table->time('cutoff_time')->default('12:00:00');

            $table->decimal('total', 15, 2)->default(0);
            $table->decimal('remaining_balance', 15, 2)->default(0);

            $table->string('status')->default('open');      // open, closed, paid
            $table->timestamp('paid_at')->nullable();       // actual fully paid date

            // Late-interest terms for the whole batch. The custodian assigns a
            // due date and a per-day percentage; interest accrues daily on the
            // batch's outstanding balance from the day after `due_date`.
            // `late_interest_date` is the accrual cursor (last day already
            // charged) so the daily job can run idempotently.
            $table->date('due_date')->nullable();
            $table->decimal('late_rate_percent', 5, 2)->nullable();
            $table->date('late_interest_date')->nullable();
            $table->decimal('late_interest_amount', 15, 2)->default(0); // Cumulative interest charged
            $table->timestamp('late_interest_applied_at')->nullable();

            $table->timestamp('created_at')->useCurrent();

            $table->unique(['supplier_id', 'code']);
            $table->index(['supplier_id', 'start_date', 'end_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_batches');
    }
};
