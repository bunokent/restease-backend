<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pre-registrations are submitted by visitors (who supply the same details
     * required to create a client) or by existing clients (a lightweight
     * pre-order). Admin/frontdesk review converts an approved submission into
     * a real client and/or client package. No payment is taken here.
     */
    public function up(): void
    {
        Schema::create('pre_registrations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->enum('applicant_type', ['visitor', 'client']);
            $table->foreignUuid('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('service_package_id')->constrained()->cascadeOnDelete();
            $table->enum('payment_frequency', ['monthly', 'one_time_payment']);
            $table->integer('installment_term')->nullable(); // years

            // Visitor details — mirror the client creation fields. Null for client pre-orders.
            $table->string('f_name')->nullable();
            $table->string('l_name')->nullable();
            $table->string('m_name')->nullable();
            $table->enum('sex', ['male', 'female'])->nullable();
            $table->date('dob')->nullable();
            $table->string('address')->nullable();
            $table->string('contact_number')->nullable();
            $table->string('email')->nullable();
            $table->enum('civil_status', ['single', 'married', 'widowed'])->nullable();

            // Optional beneficiary requested at submission time.
            $table->string('beneficiary_name')->nullable();
            $table->date('beneficiary_birthdate')->nullable();
            $table->string('beneficiary_relationship')->nullable();

            // Review state.
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->text('remarks')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('client_package_id')->nullable()->constrained()->nullOnDelete();

            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('client_id');
            $table->index('email');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pre_registrations');
    }
};
