<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('caskets', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->string('color');
            $table->string('size');
            $table->decimal('price', 10, 2);
            $table->unsignedInteger('mfg_point')->default(0);
            $table->decimal('stock')->default(0);
            $table->boolean('is_purchasable')->default(false);
            $table->string('image_path')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('caskets');
    }
};
