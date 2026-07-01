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
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('f_name');
            $table->string('l_name');
            $table->string('m_name')->nullable();
            $table->enum('sex', ['male', 'female']);
            $table->timestamp('dob');
            $table->string('address');
            $table->string('contact_number');
            $table->enum('civil_status', ['single', 'married', 'widowed']);
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('client_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_package_id')->constrained()->cascadeOnDelete();
            $table->integer('quantity');
            $table->enum('status', ['active', 'suspended', 'transferred'])->default('active');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('client_package_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_package_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->enum('mode_of_payment', ['monthly', 'annually', 'quarterly', 'one_time_payment'])->default('monthly');
            $table->timestamp('start_date');
            $table->timestamp('end_date');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('beneficiaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_package_detail_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestamp('beneficiary_birthdate');
            $table->string('beneficiary_relationship');
            $table->timestamp('created_at')->useCurrent();
        });

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('client_package_details');
        Schema::dropIfExists('beneficiaries');
        Schema::dropIfExists('client_packages');
        Schema::dropIfExists('clients');
    }
};
