<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transports', function (Blueprint $table) {
            $table->id();

            // Auto-generated reference, e.g. "TRN-2026-0042"
            $table->string('transport_number')->unique();

            // Which request is being fulfilled
            $table->foreignUuid('request_id')
                ->constrained('requests')
                ->cascadeOnDelete();

            // The rider (an employee)
            $table->foreignUuid('rider_id')
                ->nullable()
                ->constrained('employees')
                ->nullOnDelete();

            // The PC who dispatched it
            $table->foreignUuid('dispatched_by')
                ->constrained('employees')
                ->nullOnDelete();

            $table->enum('status', [
                'pending',     // created, no rider assigned
                'assigned',    // rider assigned, awaiting pickup
                'picked_up',   // rider collected items from PC
                'in_transit',  // rider en route to requestor
                'delivered',   // rider handed over, awaiting employee confirmation
                'completed',   // employee confirmed receipt
                'failed',      // delivery attempt failed
                'cancelled',   // cancelled before pickup
            ])->default('pending');

            // Timeline
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('picked_up_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('completed_at')->nullable();

            // Snapshot of recipient info at dispatch time
            $table->string('recipient_name');
            $table->string('recipient_phone')->nullable();
            $table->text('delivery_address');

            // Notes
            $table->text('notes')->nullable();           // PC → rider
            $table->text('rider_notes')->nullable();     // rider on completion
            $table->text('failure_reason')->nullable();

            // Proof of delivery
            $table->string('proof_of_delivery_path')->nullable();
            $table->string('proof_of_delivery_url')->nullable();
            $table->string('received_by_name')->nullable();

            // ackno receipt
            $table->string('acknowledgement_receipt_path')->nullable();
            $table->string('acknowledgement_receipt_url')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('scheduled_at');
            $table->index(['rider_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transports');
    }
};
