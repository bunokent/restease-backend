<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('caskets', function (Blueprint $table) {
            $table->id(); // ✅ BIGINT auto-increment
            $table->string('type');
            $table->string('color');
            $table->string('size');
            $table->decimal('price', 10, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('caskets');
    }
};