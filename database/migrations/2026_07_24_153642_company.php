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
            $table->string('main_color');
            $table->string('accent_color');
            $table->string('vission');
            $table->string('mission');
            $table->string('address');
            $table->string('phone_number');
            $table->string('email')->unique();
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
