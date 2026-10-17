<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // ── Per-payroll deduction line items ─────────────────────
        // A payroll can carry any number of deductions instead of a single
        // amount + notes, so each one is its own row.
        Schema::create('payroll_deductions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('payroll_id')
                ->constrained('payrolls')
                ->cascadeOnDelete();
            $table->string('note');
            $table->decimal('amount', 12, 2);
            $table->timestamps();
        });

        // ── Per-payroll bonus line items ─────────────────────────
        Schema::create('payroll_bonuses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('payroll_id')
                ->constrained('payrolls')
                ->cascadeOnDelete();
            $table->string('note');
            $table->decimal('amount', 12, 2);
            $table->timestamps();
        });

        // ── Payroll totals ───────────────────────────────────────
        // Net pay is now gross − deductions + bonuses, so the bonus total is
        // cached beside the deduction total. The free-text deduction notes are
        // replaced by the deduction line items above.
        Schema::table('payrolls', function (Blueprint $table) {
            $table->decimal('total_bonuses', 12, 2)->default(0);
            $table->dropColumn('deduction_notes');
        });

        // Carry any existing lump-sum deduction over as a single line item so the
        // cached total and the new line items stay consistent.
        $now = now();

        DB::table('payrolls')
            ->where('total_deductions', '>', 0)
            ->orderBy('id')
            ->get(['id', 'total_deductions'])
            ->each(function ($payroll) use ($now) {
                DB::table('payroll_deductions')->insert([
                    'id' => (string) Str::uuid(),
                    'payroll_id' => $payroll->id,
                    'note' => 'Carried-over deductions',
                    'amount' => $payroll->total_deductions,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payrolls', function (Blueprint $table) {
            $table->text('deduction_notes')->nullable();
            $table->dropColumn('total_bonuses');
        });

        Schema::dropIfExists('payroll_bonuses');
        Schema::dropIfExists('payroll_deductions');
    }
};
