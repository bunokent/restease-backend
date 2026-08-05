<?php

use App\Enums\ItemType;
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
        Schema::create('items', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->string('name')->unique();
            $table->enum('type', array_column(ItemType::cases(), 'value'));
            $table->string('unit');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('item_details', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('item_id')->constrained()->cascadeOnDelete();

            $table->string('description')->unique();
        });

        Schema::create('item_inventories', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('item_id')->constrained()->cascadeOnDelete();

            $table->decimal('stock');
        });

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('item_details');
        Schema::dropIfExists('item_inventories');
        Schema::dropIfExists('items');
    }
};
