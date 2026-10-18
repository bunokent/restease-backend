<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Completion proofs submitted by the responsible employee against a
     * fulfillment record. Multiple proofs are allowed so an employee can add
     * more evidence after the admin returns a submission for correction.
     */
    public function up(): void
    {
        Schema::create('job_fulfillment_proofs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('job_fulfillment_id')->constrained()->cascadeOnDelete();
            $table->string('file_path');
            $table->string('file_url');
            $table->string('original_name')->nullable();
            $table->foreignUuid('uploaded_by')->nullable()
                ->constrained('employees')
                ->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index('job_fulfillment_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('job_fulfillment_proofs');
    }
};
