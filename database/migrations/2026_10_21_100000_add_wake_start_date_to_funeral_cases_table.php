<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The wake schedule board used to date rows from `created_at` (when the
     * case was filed), which is rarely the day the wake actually starts.
     * `wake_start_date` is the date staff pick for the wake; rows without one
     * fall back to `created_at` in the board resource.
     */
    public function up(): void
    {
        Schema::table('funeral_cases', function (Blueprint $table) {
            $table->date('wake_start_date')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('funeral_cases', function (Blueprint $table) {
            $table->dropColumn('wake_start_date');
        });
    }
};
