<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * External (third-party) service providers can have contact information
     * recorded alongside their name — used by cremation records and available
     * to every fulfillment record.
     */
    public function up(): void
    {
        Schema::table('job_fulfillments', function (Blueprint $table) {
            $table->string('provider_contact')->nullable()->after('service_provider');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('job_fulfillments', function (Blueprint $table) {
            $table->dropColumn('provider_contact');
        });
    }
};
