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
        Schema::table('company', function (Blueprint $table) {
            if (Schema::hasColumn('company', 'main_color')) {
                $table->dropColumn('main_color');
            }
            if (Schema::hasColumn('company', 'accent_color')) {
                $table->dropColumn('accent_color');
            }
            if (! Schema::hasColumn('company', 'office_hours')) {
                $table->string('office_hours')->nullable()->after('phone_number');
            }
            if (! Schema::hasColumn('company', 'emergency_support_number')) {
                $table->string('emergency_support_number')->nullable()->after('office_hours');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('company', function (Blueprint $table) {
            if (Schema::hasColumn('company', 'emergency_support_number')) {
                $table->dropColumn('emergency_support_number');
            }
            if (Schema::hasColumn('company', 'office_hours')) {
                $table->dropColumn('office_hours');
            }
            $table->string('main_color')->nullable();
            $table->string('accent_color')->nullable();
        });
    }
};
