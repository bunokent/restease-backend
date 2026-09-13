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
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_package_id')->constrained()->cascadeOnDelete();
            $table->integer('quantity');
            $table->enum('status', ['active', 'suspended', 'transferred'])->default('active');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('client_package_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_package_id')->constrained()->cascadeOnDelete();
            $table->integer('installment_term')->nullable(); // in years (e.g., 1, 2, 3)
            $table->decimal('total_amount', 10, 2); // total price of the package
            $table->decimal('amount_per_installment', 10, 2)->nullable(); // calculated amount per payment
            $table->enum('mode_of_payment', ['monthly', 'annually', 'quarterly', 'one_time_payment'])->default('monthly');
            $table->enum('payment_status', ['pending', 'partial', 'fully_paid', 'overdue'])->default('pending');
            $table->enum('service_status', ['pending', 'ready_for_use', 'in_use', 'completed', 'cancelled'])->default('pending');
            $table->date('service_start_date')->nullable();
            $table->date('service_end_date')->nullable();
            $table->date('payment_start_date');
            $table->date('payment_end_date');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('beneficiaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_package_detail_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->date('beneficiary_birthdate');
            $table->string('beneficiary_relationship');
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
