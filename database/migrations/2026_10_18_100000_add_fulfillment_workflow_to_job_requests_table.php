<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Extends the job request workflow so an approved request moves through
     * fulfillment and admin verification before it can be completed:
     *
     * pending -> approved -> in_progress -> pending_verification -> completed
     */
    public function up(): void
    {
        // The original status column is a DB-level enum/check constraint. Drop it
        // on PostgreSQL first so the new workflow statuses are accepted, then let
        // Laravel rebuild the column as a plain string on every driver.
        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE job_requests DROP CONSTRAINT IF EXISTS "job_requests_status_check"');
        }

        Schema::table('job_requests', function (Blueprint $table) {
            $table->string('status', 50)->default('pending')->change();
        });

        Schema::table('job_requests', function (Blueprint $table) {
            $table->timestamp('submitted_at')->nullable()->after('reviewed_at');
            $table->text('submission_remarks')->nullable()->after('submitted_at');
            $table->text('correction_reason')->nullable()->after('submission_remarks');
            $table->timestamp('verified_at')->nullable()->after('correction_reason');
            $table->foreignUuid('verified_by')->nullable()->after('verified_at')
                ->constrained('employees')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('job_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('verified_by');
            $table->dropColumn([
                'submitted_at',
                'submission_remarks',
                'correction_reason',
                'verified_at',
            ]);
        });

        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE job_requests DROP CONSTRAINT IF EXISTS "job_requests_status_check"');
            DB::statement('ALTER TABLE job_requests ADD CONSTRAINT "job_requests_status_check" CHECK ("status" in (\'pending\', \'approved\', \'disapproved\', \'cancelled\', \'completed\'))');
        }

        Schema::table('job_requests', function (Blueprint $table) {
            $table->enum('status', ['pending', 'approved', 'disapproved', 'cancelled', 'completed'])->default('pending')->change();
        });
    }
};
