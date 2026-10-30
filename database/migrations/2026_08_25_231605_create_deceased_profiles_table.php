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
        Schema::create('deceased_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Optional: body-retrieval records can exist before a client is known.
            $table->foreignUuid('client_id')->nullable()->constrained()->nullOnDelete();
            $table->string('f_name');
            $table->string('l_name');
            $table->string('m_name')->nullable();
            $table->enum('sex', ['male', 'female'])->default('female');
            $table->date('dob')->nullable();
            $table->string('place_of_death')->nullable();
            $table->enum('civil_status', ['single', 'married', 'widow', 'separated'])->nullable();
            $table->string('religion')->nullable();
            $table->string('nationality')->nullable();
            $table->string('occupation')->nullable();
            $table->string('name_of_father')->nullable();
            $table->string('mother_maid_name')->nullable();
            $table->string('informant_name')->nullable();
            $table->string('relationship')->nullable();
            $table->string('phone_number')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('funeral_cases', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('deceased_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_package_id')->unique()->constrained()->cascadeOnDelete();
            $table->ForeignUuid('chapel_id')->nullable()->constrained()->nullOnDelete();
            $table->string('address')->nullable();
            $table->string('case_number');
            $table->date('wake_start_date')->nullable();
            $table->date('interment_date')->nullable();
            $table->time('interment_time')->nullable();
            $table->string('interment_place')->nullable();
            $table->enum('interment_type', ['burial', 'cremation'])->nullable();
            $table->string('notes')->nullable();
            $table->enum('status', ['pending', 'ongoing', 'completed'])->default('pending');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('funeral_cases');
        Schema::dropIfExists('deceased_profiles');
    }
};
