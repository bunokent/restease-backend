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
            $table->enum('type', array_column(ItemType::cases(), 'value'))->default('standard');
            $table->string('unit');
            $table->boolean('is_wake_item')->default(false);
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('item_details', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('casket_id')->nullable()->constrained('caskets')->cascadeOnDelete();

            $table->string('item_number')->unique();
            $table->string('description')->unique();
            $table->decimal('rop')->default(0);
            $table->decimal('stock')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('item_details');
        Schema::dropIfExists('items');
    }
};
