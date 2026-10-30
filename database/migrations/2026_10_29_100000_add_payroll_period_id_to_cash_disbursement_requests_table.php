<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Links a cash disbursement request back to the payroll period it settles.
 *
 * HR raises one disbursement request per payroll period from the period
 * details page, covering the net total of the period's payslips. The link lets
 * the period show the request's progress and blocks a second request for the
 * same period.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('cash_disbursement_requests', function (Blueprint $table) {
            $table->foreignUuid('payroll_period_id')
                ->nullable()
                ->after('employee_id')
                ->constrained('payroll_periods')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cash_disbursement_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payroll_period_id');
        });
    }
};
