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
        // ── Payroll periods, one per role ────────────────────────
        // Each period covers a date range for a single role, so every role
        // can run its own payroll window independently. Overlapping ranges
        // for the same role are rejected at the application level.
        Schema::create('payroll_periods', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('role_id')
                ->constrained('roles')
                ->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status')->default('open'); // open, closed
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['role_id', 'start_date', 'end_date']);
        });

        // ── Per-employee payslip for a period ────────────────────
        Schema::create('payslips', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('payroll_period_id')
                ->constrained('payroll_periods')
                ->cascadeOnDelete();
            $table->foreignUuid('employee_id')
                ->constrained('employees')
                ->cascadeOnDelete();

            $table->integer('task_count')->default(0);
            $table->decimal('gross_amount', 12, 2)->default(0);
            $table->decimal('total_deductions', 12, 2)->default(0);
            $table->decimal('net_amount', 12, 2)->default(0);
            $table->string('status')->default('draft'); // draft, finalized, paid, void
            $table->string('payslip_number')->nullable()->unique(); // PYN-YYYY-000001
            $table->string('acknowledgement_number')->nullable()->unique(); // ACKPY-YYYY-000001
            $table->date('date_paid')->nullable(); // set when the payslip is marked as paid
            $table->text('deduction_notes')->nullable();
            $table->timestamps();

            $table->unique(['payroll_period_id', 'employee_id']);
        });

        // ── Global payroll settings (singleton row) ─────────────
        // Holds the hours that count as night work for night-rate pricing.
        // Deliberately a plain auto-increment id (not a uuid) — it is a
        // settings row, not a business record.
        Schema::create('payroll_settings', function (Blueprint $table) {
            $table->id();
            $table->time('night_starts')->default('18:00:00'); // 6:00 PM
            $table->time('night_ends')->default('01:00:00'); // 1:00 AM
            $table->timestamps();
        });

        // ── Individual task line items (polymorphic source) ──────
        // source_type is the task model and source_id its key. Sources include
        // both uuid keys (body_retrieval_records) and bigint keys
        // (manufactured_caskets), so the id is stored as a string.
        Schema::create('payslip_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('payslip_id')
                ->constrained('payslips')
                ->cascadeOnDelete();

            $table->string('source_type'); // App\Models\BodyRetrievalRecord, App\Models\ManufacturedCasket
            $table->string('source_id');

            $table->foreignId('role_id')
                ->constrained('roles')
                ->restrictOnDelete();

            $table->string('rate_type'); // day, night, flat
            $table->decimal('rate', 12, 2);

            // Hours worked, for hourly roles (drivers): the time between
            // retrieved_at and arrived_at. Per-task roles (manufacturing) leave
            // it null and are paid their flat rate per finished task.
            $table->decimal('hours_worked', 6, 2)->nullable();

            $table->decimal('amount', 12, 2);
            $table->timestamps();

            // A task is paid once per role — a single casket yields one item each
            // for the carpenter, painter and designer.
            $table->unique(['source_type', 'source_id', 'role_id']);
        });

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payslip_items');
        Schema::dropIfExists('payslips');
        Schema::dropIfExists('payroll_periods');
        Schema::dropIfExists('payroll_settings');
    }
};
