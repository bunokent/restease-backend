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
        Schema::create('job_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('job_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_type_id')->constrained()->cascadeOnDelete();
            $table->string('emp_role');
            $table->string('description');
            $table->enum('status', ['pending', 'approved', 'disapproved', 'cancelled', 'completed'])->default('pending');
            $table->timestamp('urgency')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('job_fulfillments', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('job_request_id')->constrained()->cascadeOnDelete();
            $table->decimal('price');
            $table->string('service_provider');
            $table->enum('mode_of_payment', ['cash', 'credit'])->default('cash');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('job_fulfillments');
        Schema::dropIfExists('job_requests');
        Schema::dropIfExists('job_types');
    }
};
