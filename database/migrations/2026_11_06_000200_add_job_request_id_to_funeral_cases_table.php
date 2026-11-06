<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A funeral case may optionally be linked to a job request — for example
     * the "Cremation" job request raised for it. The link is nullable because
     * most cases never get a cremation request.
     */
    public function up(): void
    {
        Schema::table('funeral_cases', function (Blueprint $table) {
            $table->foreignUuid('job_request_id')->nullable()->after('body_retrieval_record_id')
                ->constrained('job_requests')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('funeral_cases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('job_request_id');
        });
    }
};
