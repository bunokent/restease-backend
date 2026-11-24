<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('funeral_case_equipment_dispatches', function (Blueprint $table) {
            $table->foreignUuid('dispatched_by')
                ->nullable()
                ->change();
        });
    }

    public function down(): void
    {
        Schema::table('funeral_case_equipment_dispatches', function (Blueprint $table) {
            $table->foreignUuid('dispatched_by')
                ->nullable(false)
                ->change();
        });
    }
};
