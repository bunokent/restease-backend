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
        Schema::table('funeral_case_equipment_dispatches', function (Blueprint $table) {
            // Captures the quantity before a custodian-requested change so
            // admins can see the diff (e.g. "1 → 5") when reviewing changes.
            $table->decimal('previous_quantity', 12, 2)
                ->nullable()
                ->after('quantity');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('funeral_case_equipment_dispatches', function (Blueprint $table) {
            $table->dropColumn('previous_quantity');
        });
    }
};
