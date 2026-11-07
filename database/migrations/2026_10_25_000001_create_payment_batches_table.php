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
            $table->date('end_date');                       // e.g. 2026-02-05  (cutoff; interest starts the day after)
            $table->time('cutoff_time')->default('12:00:00');

            $table->decimal('total', 15, 2)->default(0);
            $table->decimal('remaining_balance', 15, 2)->default(0);

            $table->string('status')->default('pending');   // pending, partially_paid, paid
            $table->timestamp('paid_at')->nullable();       // actual fully paid date

            // Late-interest terms for the whole batch. The custodian sets the
            // `interest_start_date` and a monthly percentage; interest is
            // charged once a month — starting on `interest_start_date` — on the
            // batch's outstanding balance. `late_interest_date` is the accrual
            // cursor (last month already charged) so the job runs idempotently.
            $table->date('interest_start_date')->nullable();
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
