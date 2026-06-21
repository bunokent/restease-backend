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
        Schema::create('service_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('casket_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('description');
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->string('terms')->nullable();
            $table->enum('payment_frequency', ['monthly', 'quarterly', 'annually', 'one_time'])->default('one_time');
            $table->float('price');
            $table->float('base_price');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('inclusions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_package_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('description');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inclusions');
        Schema::dropIfExists('service_packages');
    }
};
