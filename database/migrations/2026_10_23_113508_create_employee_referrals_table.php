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
        Schema::create('employee_referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->enum('type', ['internal', 'external']);
            // For internal referrals this can be null in the DB because the
            // referred employee's details are resolved at query time; for
            // external referrals it is required.
            $table->foreignUuid('referred_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('referral_name')->nullable();
            $table->string('referral_contact_number')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('employee_referrals');
    }
};
