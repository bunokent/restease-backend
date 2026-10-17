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
        // ── Weekly payroll periods ───────────────────────────────
        Schema::create('payroll_periods', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status')->default('open'); // open, closed
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['start_date', 'end_date']);
        });

        // ── Per-employee payroll for a period ────────────────────
        Schema::create('payrolls', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('payroll_period_id')
                ->constrained('payroll_periods')
                ->cascadeOnDelete();
            $table->foreignUuid('employee_id')
                ->constrained('employees')
                ->cascadeOnDelete();
            $table->foreignId('role_id')
                ->constrained('roles')
                ->restrictOnDelete();

            $table->integer('task_count')->default(0);
            $table->decimal('gross_amount', 12, 2)->default(0);
            $table->decimal('total_deductions', 12, 2)->default(0);
            $table->decimal('net_amount', 12, 2)->default(0);
            $table->string('status')->default('draft'); // draft, finalized, paid, void
            $table->text('deduction_notes')->nullable();
            $table->timestamps();

            $table->unique(['payroll_period_id', 'employee_id']);
        });

        // ── Individual task line items (polymorphic source) ──────
        // source_type is the task model and source_id its key. Sources include
        // both uuid keys (body_retrieval_records) and bigint keys
        // (manufactured_caskets), so the id is stored as a string.
        Schema::create('payroll_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('payroll_id')
                ->constrained('payrolls')
                ->cascadeOnDelete();

            $table->string('source_type'); // App\Models\BodyRetrievalRecord, App\Models\ManufacturedCasket
            $table->string('source_id');

            $table->foreignId('role_id')
                ->constrained('roles')
                ->restrictOnDelete();

            $table->string('rate_type'); // day, night, flat
            $table->decimal('rate', 12, 2);
            $table->decimal('amount', 12, 2);
            $table->timestamps();

            // A task is paid once per role — a single casket yields one item each
            // for the carpenter, painter and designer.
            $table->unique(['source_type', 'source_id', 'role_id']);
        });

        // ── Cash / cheque payments against a payroll ─────────────
        Schema::create('payroll_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('payroll_id')
                ->constrained('payrolls')
                ->cascadeOnDelete();

            $table->string('type'); // cash, cheque
            $table->decimal('amount', 12, 2);
            $table->date('paid_at');

            // Cash details.
            $table->string('invoice_number')->nullable();

            // Cheque details.
            $table->string('cheque_number')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('account_number')->nullable();
            $table->date('cheque_date')->nullable();

            $table->text('remarks')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('employees')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payroll_payments');
        Schema::dropIfExists('payroll_items');
        Schema::dropIfExists('payrolls');
        Schema::dropIfExists('payroll_periods');
    }
};
