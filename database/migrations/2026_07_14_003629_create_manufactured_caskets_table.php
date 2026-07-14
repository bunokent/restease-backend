<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manufactured_caskets', function (Blueprint $table) {
            $table->id(); // Primary key – BIGINT

            $table->foreignUuid('created_by')->constrained('employees');
            $table->foreignUuid('painted_by')->nullable()->constrained('employees');
            $table->foreignUuid('designed_by')->nullable()->constrained('employees');

            
            $table->foreignId('casket_request_id')->constrained('casket_requests')->onDelete('cascade');

            $table->string('serial_num')->unique();
            $table->enum('status', ['carpented', 'painted', 'done'])->default('carpented');
            $table->timestamp('carpented')->nullable();
            $table->timestamp('painted')->nullable();
            $table->timestamp('designed')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manufactured_caskets');
    }
};