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
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('f_name');
            $table->string('l_name');
            $table->string('m_name');
            $table->enum('sex', ['male', 'female'])->default('female');
            $table->date('dob');
            $table->string('place_of_death')->nullable();
            $table->enum('civil_status', ['single', 'married', 'widow', 'separated'])->default('single');
            $table->string('religion')->nullable();
            $table->string('nationality')->nullable();
            $table->string('occupation')->nullable();
            $table->string('name_of_father')->nullable();
            $table->string('mother_maid_name')->nullable();
            $table->string('informant_name');
            $table->string('relationship');
            $table->string('phone_number');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('funeral_cases', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('deceased_profile_id')->constrained()->cascadeOnDelete();
            $table->string('case_number');
            $table->date('interment_date');
            $table->timeTz('interment_time');
            $table->string('interment_place');
            $table->enum('interment_type', ['burial', 'cremation'])->default('burial');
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
