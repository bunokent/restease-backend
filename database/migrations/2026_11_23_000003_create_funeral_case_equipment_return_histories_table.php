<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per equipment return event, so every "who returned, when, how
     * many good / damaged / lost" is recorded. The return row itself holds
     * the single submit's data; this table is the audit trail so repeated
     * partial returns of the same dispatch keep their own history.
     */
    public function up(): void
    {
        Schema::create('funeral_case_equipment_return_histories', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('return_id')
                ->constrained('funeral_case_equipment_returns')
                ->cascadeOnDelete();

            // Denormalised so history can be read without joining the return row.
            $table->foreignUuid('funeral_case_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('dispatch_id')->constrained('funeral_case_equipment_dispatches')->cascadeOnDelete();
            $table->foreignUuid('item_detail_id')->constrained()->cascadeOnDelete();

            $table->decimal('quantity', 12, 2);
            $table->decimal('quantity_damaged', 12, 2)->default(0);
            $table->decimal('quantity_lost', 12, 2)->default(0);
            $table->text('notes')->nullable();

            // Who physically brought the items back, and when.
            $table->foreignUuid('returned_by')->constrained('employees')->nullOnDelete();
            $table->timestamp('returned_at')->useCurrent();

            $table->timestamps();

            $table->index(['return_id', 'returned_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('funeral_case_equipment_return_histories');
    }
};
