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
        Schema::create('requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('employee_id')->constrained()->cascadeOnDelete();
            $table->string('request_number')->unique();
            $table->string('emp_role');
            $table->enum('status', ['pending', 'approved', 'declined', 'cancelled', 'completed'])->default('pending');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('request_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('edited_by')->nullable()->constrained('employees', 'id')->cascadeOnDelete();
            $table->foreignUuid('item_detail_id')->nullable()->constrained()->cascadeOnDelete();

            $table->decimal('quantity', 10, 2);
            $table->enum('status', ['pending', 'approved', 'declined', 'cancelled', 'completed'])->default('pending');
            $table->string('reason')->nullable();
            $table->string('declined_reason')->nullable();
            $table->date('needed_at');
            $table->text('image_path')->nullable();
            $table->text('image_url')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->decimal('quantity_received')->nullable()->default(0);
        });

        Schema::create('request_item_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_item_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('edited_by')->nullable()->constrained('employees', 'id')->cascadeOnDelete();
            $table->foreignUuid('item_detail_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 10, 2);
            $table->enum('status', ['pending', 'approved', 'declined', 'cancelled', 'completed'])->default('pending');
            $table->string('reason')->nullable();
            $table->date('needed_at');
            $table->text('image_path')->nullable();
            $table->text('image_url')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('request_item_updates');
        Schema::dropIfExists('request_items');
        Schema::dropIfExists('requests');
    }
};
