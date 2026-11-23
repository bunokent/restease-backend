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
            $table->json('available_payment_frequencies');
            $table->float('price');
            $table->float('base_price');
            $table->float('discount')->default(0)->after('base_price');
            $table->float('one_time_payment_discount')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('inclusions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('description');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('service_package_inclusions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inclusion_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_package_id')->constrained()->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_package_inclusions');
        Schema::dropIfExists('inclusions');
        Schema::dropIfExists('service_packages');
    }
};
