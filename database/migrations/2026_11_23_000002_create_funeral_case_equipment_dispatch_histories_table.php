<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per equipment dispatch event, so every "who dispatched, when,
     * how many" is recorded even when the same item is dispatched repeatedly
     * to the same case. The main dispatch row stays the running aggregate;
     * this table is the audit trail.
     */
    public function up(): void
    {
        Schema::create('funeral_case_equipment_dispatch_histories', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('dispatch_id')
                ->constrained('funeral_case_equipment_dispatches')
                ->cascadeOnDelete();

            // Denormalised so history can be read without joining the dispatch row.
            $table->foreignUuid('funeral_case_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('item_detail_id')->constrained()->cascadeOnDelete();

            $table->decimal('quantity', 12, 2);

            // Who physically delivered the items, and when.
            $table->foreignUuid('dispatched_by')->constrained('employees')->nullOnDelete();
            $table->timestamp('dispatched_at')->useCurrent();

            // Echoed back by the client so a double-submit can be recognised.
            $table->uuid('client_request_id')->nullable();

            $table->timestamps();

            $table->index(['dispatch_id', 'dispatched_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('funeral_case_equipment_dispatch_histories');
    }
};
