<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Equipment condition tracking for wake dispatches.
     *
     * - Repeated dispatches of the same item to the same case are now allowed,
     *   so the dispatch row's `quantity` accumulates and the original unique
     *   `(case, item)` index simply keeps it to one running row per item.
     * - Damaged / lost units never come back to stock, so they are tracked
     *   separately from the good `quantity_returned`.
     * - `client_request_id` is echoed back by the client on every submit so a
     *   double-submit can be recognised and ignored (idempotency).
     */
    public function up(): void
    {
        Schema::table('funeral_case_equipment_dispatches', function (Blueprint $table) {
            $table->decimal('quantity_damaged', 12, 2)->default(0);
            $table->decimal('quantity_lost', 12, 2)->default(0);
            $table->uuid('client_request_id')->nullable();
        });

        Schema::table('funeral_case_equipment_returns', function (Blueprint $table) {
            $table->decimal('quantity_damaged', 12, 2)->default(0);
            $table->decimal('quantity_lost', 12, 2)->default(0);
            $table->text('notes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('funeral_case_equipment_dispatches', function (Blueprint $table) {
            $table->dropColumn(['quantity_damaged', 'quantity_lost', 'client_request_id']);
        });

        Schema::table('funeral_case_equipment_returns', function (Blueprint $table) {
            $table->dropColumn(['quantity_damaged', 'quantity_lost', 'notes']);
        });
    }
};
