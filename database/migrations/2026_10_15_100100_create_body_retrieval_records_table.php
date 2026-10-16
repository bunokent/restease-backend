<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('body_retrieval_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('deceased_profile_id')
                ->constrained('deceased_profiles')
                ->cascadeOnDelete();

            $table->string('hospital_or_morgue')->nullable();

            $table->foreignUuid('driver_id')
                ->nullable()
                ->constrained('employees')
                ->nullOnDelete();

            $table->timestamp('retrieved_at')->nullable();
            $table->timestamp('arrived_at')->nullable();

            // Death certificate is stored on the private disk; the path is kept here.
            $table->string('death_certificate_path')->nullable();
            $table->boolean('death_certificate_received')->default(false);
            $table->timestamp('death_certificate_received_at')->nullable();

            $table->foreignUuid('created_by')
                ->nullable()
                ->constrained('employees')
                ->nullOnDelete();

            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('arrived_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('body_retrieval_records');
    }
};
