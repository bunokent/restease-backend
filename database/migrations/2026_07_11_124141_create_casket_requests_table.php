<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('casket_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();  // ✅ UUID Primary Key
            $table->foreignUuid('casket_id')->constrained('caskets')->onDelete('cascade');
            $table->date('deadline');
            $table->string('custom_size')->nullable();
            $table->string('custom_color')->nullable();
            $table->decimal('custom_price', 10, 2)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('casket_requests');
    }
};