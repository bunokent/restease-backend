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

        Schema::create('company', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('company_name');
            $table->string('logo_path')->nullable();
            $table->text('vision');
            $table->text('mission');
            $table->string('address');
            $table->string('phone_number');
            $table->string('email')->unique();
            $table->string('office_hours')->nullable();
            $table->string('emergency_support_number')->nullable();
            $table->timestamps();
        });

        /**
         * Reverse the migrations.
         */
    }

    public function down(): void
    {
        //
    }
};
