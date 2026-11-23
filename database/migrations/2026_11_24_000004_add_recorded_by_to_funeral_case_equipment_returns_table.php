<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('funeral_case_equipment_returns', function (Blueprint $table) {
            $table->foreignUuid('recorded_by')
                ->nullable()
                ->constrained('employees')
                ->nullOnDelete()
                ->after('returned_by');
        });
    }

    public function down(): void
    {
        Schema::table('funeral_case_equipment_returns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recorded_by');
        });
    }
};
