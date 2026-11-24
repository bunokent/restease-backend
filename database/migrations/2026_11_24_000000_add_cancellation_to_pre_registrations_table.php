<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Clients may cancel their own pending pre-orders. Cancellations stay in
     * the same queue so admin/frontdesk can see the reason and outcome.
     */
    public function up(): void
    {
        // PostgreSQL encodes enum columns as check constraints; drop the old
        // one before widening the status values, matching the job-request
        // workflow migration already used in this project.
        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE pre_registrations DROP CONSTRAINT IF EXISTS "pre_registrations_status_check"');
        }

        Schema::table('pre_registrations', function (Blueprint $table) {
            $table->string('status', 50)->default('pending')->change();
            $table->text('cancellation_reason')->nullable()->after('rejection_reason');
            $table->timestamp('cancelled_at')->nullable()->after('cancellation_reason');
        });
    }

    public function down(): void
    {
        Schema::table('pre_registrations', function (Blueprint $table) {
            $table->dropColumn(['cancellation_reason', 'cancelled_at']);
        });

        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE pre_registrations DROP CONSTRAINT IF EXISTS "pre_registrations_status_check"');
            DB::statement('ALTER TABLE pre_registrations ADD CONSTRAINT "pre_registrations_status_check" CHECK ("status" in (\'pending\', \'approved\', \'rejected\'))');
        }

        Schema::table('pre_registrations', function (Blueprint $table) {
            $table->enum('status', ['pending', 'approved', 'rejected'])
                ->default('pending')
                ->change();
        });
    }
};
