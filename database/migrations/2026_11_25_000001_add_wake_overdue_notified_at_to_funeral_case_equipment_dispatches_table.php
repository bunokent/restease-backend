<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When an overdue wake-item alert was last sent for this dispatch.
     *
     * Null means the item has never been flagged (or its flag was reset after
     * the day-limit setting changed), so the daily check may notify again.
     */
    public function up(): void
    {
        Schema::table('funeral_case_equipment_dispatches', function (Blueprint $table) {
            $table->timestamp('wake_overdue_notified_at')
                ->nullable()
                ->after('returned_at');
        });
    }

    public function down(): void
    {
        Schema::table('funeral_case_equipment_dispatches', function (Blueprint $table) {
            $table->dropColumn('wake_overdue_notified_at');
        });
    }
};
