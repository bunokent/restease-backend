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
        Schema::create('employees', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();

            $table->string('code')->unique();
            $table->enum('employment_status', ['active', 'resigned', 'terminated'])->default('active');

            $table->string('f_name');
            $table->string('l_name');
            $table->string('m_name');
            $table->enum('sex', ['male', 'female']);
            $table->date('dob');
            $table->string('civil_status');
            $table->string('contact_number');
            $table->string('address');
            // E-signature captured on create/edit — a base64 PNG data URL.
            $table->text('signature')->nullable();

            $table->timestamp('created_at')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
