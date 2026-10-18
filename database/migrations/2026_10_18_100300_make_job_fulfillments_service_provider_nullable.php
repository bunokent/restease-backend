<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Internal service providers point at an employee record, so the legacy
     * free-text `service_provider` column must allow NULL.
     */
    public function up(): void
    {
        Schema::table('job_fulfillments', function (Blueprint $table) {
            $table->string('service_provider')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('job_fulfillments', function (Blueprint $table) {
            $table->string('service_provider')->nullable(false)->change();
        });
    }
};
