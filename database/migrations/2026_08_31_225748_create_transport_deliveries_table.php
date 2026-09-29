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

            $table->foreignId('request_item_id')
                ->constrained('request_items')
                ->cascadeOnDelete();

            // Snapshot of what was dispatched
            $table->string('item_name');
            $table->string('item_unit')->nullable();
            $table->decimal('quantity', 10, 2);
            $table->decimal('quantity_received', 10, 2)->nullable()->default(0)->after('quantity');

            $table->text('notes')->nullable();

            $table->timestamps();

            // One line per request item per transport
            $table->unique(['transport_id', 'request_item_id']);

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transport_deliveries');
    }
};
