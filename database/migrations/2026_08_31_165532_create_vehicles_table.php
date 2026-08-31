<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();

            $table->string('name');
            $table->string('type');
            $table->string('plate_number')->unique();
            $table->string('model')->nullable();
            $table->string('color')->nullable();

            $table->enum('status', [
                'available',
                'in_use',
                'maintenance',
                'inactive',
            ])->default('available');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicles');
    }
};
