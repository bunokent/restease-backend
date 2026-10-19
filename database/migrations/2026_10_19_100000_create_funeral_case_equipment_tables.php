<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Reusable (Fixed) equipment dispatched to a funeral case, plus the
     * individual return batches that bring that stock back.
     *
     * One dispatch row per case + item detail, so a repeated submission
     * cannot silently deduct the same stock twice.
     */
    public function up(): void
    {
        Schema::create('funeral_case_equipment_dispatches', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('funeral_case_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('item_detail_id')->constrained()->cascadeOnDelete();

            $table->decimal('quantity', 12, 2);
            $table->decimal('quantity_returned', 12, 2)->default(0);

            // dispatched | partially_returned | returned
            $table->string('status')->default('dispatched');

            $table->foreignUuid('dispatched_by')
                ->nullable()
                ->constrained('employees')
                ->nullOnDelete();

            $table->timestamp('dispatched_at')->useCurrent();
            $table->timestamp('returned_at')->nullable();

            $table->timestamps();

            $table->unique(['funeral_case_id', 'item_detail_id'], 'case_item_dispatch_unique');
        });

        Schema::create('funeral_case_equipment_returns', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('dispatch_id')
                ->constrained('funeral_case_equipment_dispatches')
                ->cascadeOnDelete();

            $table->decimal('quantity', 12, 2);

            $table->foreignUuid('returned_by')
                ->nullable()
                ->constrained('employees')
                ->nullOnDelete();

            $table->timestamp('returned_at')->useCurrent();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('funeral_case_equipment_returns');
        Schema::dropIfExists('funeral_case_equipment_dispatches');
    }
};
