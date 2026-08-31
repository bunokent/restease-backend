<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transport_deliveries', function (Blueprint $table) {
            $table->id();

            $table->foreignId('transport_id')
                ->constrained('transports')
                ->cascadeOnDelete();

            $table->foreignId('request_item_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 10, 2);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transport_deliveries');
    }
};
