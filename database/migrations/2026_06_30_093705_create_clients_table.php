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
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('f_name');
            $table->string('l_name');
            $table->string('m_name')->nullable();
            $table->enum('sex', ['male', 'female']);
            $table->date('dob');
            $table->string('address');
            $table->string('contact_number');
            $table->string('email')->nullable()->unique();
            $table->enum('civil_status', ['single', 'married', 'widowed']);
            $table->enum('status', ['active', 'inactive', 'deceased'])->default('active');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('client_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_package_id')->constrained()->cascadeOnDelete();
            $table->integer('quantity');
            $table->enum('status', ['active', 'suspended', 'transferred', 'ready_for_use', 'subject_for_approval', 'used'])->default('active');
            $table->foreignId('transferred_to_package_id')->nullable()->constrained('client_packages')->nullOnDelete();
            $table->foreignId('transferred_from_package_id')->nullable()->constrained('client_packages')->nullOnDelete();
            $table->timestamp('transferred_at')->nullable();
            $table->foreignUuid('transferred_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('client_package_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_package_id')->constrained()->cascadeOnDelete();
            $table->integer('installment_term')->nullable();
            $table->decimal('total_amount', 10, 2);
            $table->decimal('payment_amount', 10, 2)->nullable();
            $table->enum('payment_frequency', ['monthly', 'annually', 'quarterly', 'one_time_payment'])->default('monthly');
            $table->enum('payment_status', ['pending', 'partial', 'fully_paid', 'overdue'])->default('pending');
            $table->enum('service_status', ['pending', 'ongoing', 'completed', 'cancelled'])->default('pending');
            $table->date('service_start_date')->nullable();
            $table->date('service_end_date')->nullable();
            $table->date('payment_start_date');
            $table->date('payment_end_date');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('beneficiaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_package_detail_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->date('beneficiary_birthdate');
            $table->string('beneficiary_relationship');
            $table->enum('status', ['active', 'inactive', 'deceased'])->default('active');
            $table->timestamp('created_at')->useCurrent();
        });

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('beneficiaries');
        Schema::dropIfExists('client_package_details');
        Schema::dropIfExists('client_packages');
        Schema::dropIfExists('clients');
    }
};
