<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A driver's shift is now split across the day and night windows, so a
     * single task can produce more than one line item (one per rate type).
     * Widen the uniqueness to include the rate type.
     */
    public function up(): void
    {
        Schema::table('payslip_items', function (Blueprint $table) {
            $table->dropUnique(['source_type', 'source_id', 'role_id']);
            $table->unique(['source_type', 'source_id', 'role_id', 'rate_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payslip_items', function (Blueprint $table) {
            $table->dropUnique(['source_type', 'source_id', 'role_id', 'rate_type']);
            $table->unique(['source_type', 'source_id', 'role_id']);
        });
    }
};
