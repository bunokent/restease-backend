<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Adds the review/processing fields used by the admin job request
     * workflow: pending -> approved | disapproved -> completed.
     */
    public function up(): void
    {
        Schema::table('job_requests', function (Blueprint $table) {
            $table->foreignUuid('reviewed_by')
                ->nullable()
                ->after('employee_id')
                ->constrained('employees')
                ->nullOnDelete();

            $table->timestamp('reviewed_at')->nullable()->after('status');
            $table->text('rejection_reason')->nullable()->after('reviewed_at');
            $table->text('remarks')->nullable()->after('rejection_reason');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('job_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['reviewed_at', 'rejection_reason', 'remarks']);
        });
    }
};
