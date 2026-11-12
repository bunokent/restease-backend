<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interment_assignments', function (Blueprint $table) {
            $table->id();

            // One assignment per funeral case.
            $table->foreignUuid('funeral_case_id')
                ->constrained('funeral_cases')
                ->cascadeOnDelete();

            // The driver (must have the Driver role) who conveys the deceased.
            $table->foreignUuid('driver_id')
                ->constrained('employees');

            // The vehicle used for the interment trip.
            // The `vehicle` table uses a big-integer `$table->id()`, so we
            // use `foreignId()` here (not `foreignUuid()`).
            $table->foreignId('vehicle_id')
                ->constrained('vehicles');

            // The admin/frontdesk who made the assignment.
            $table->foreignUuid('assigned_by')
                ->constrained('employees')
                ->nullOnDelete();

            $table->enum('status', [
                'assigned',     // admin/frontdesk assigned driver + vehicle
                'picked_up',    // driver confirmed pick-up of the deceased
                'in_transit',   // driver departed for the interment place
                'completed',    // driver confirmed the interment is done
                'failed',       // trip could not be completed
                'refused',      // driver refused the assignment
            ])->default('assigned');

            // Timeline — picked_up_at starts the payable time frame.
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('picked_up_at')->nullable();
            $table->timestamp('in_transit_at')->nullable();
            $table->timestamp('completed_at')->nullable();

            // Who confirmed completion (the driver). Nullable until the
            // interment is actually completed.
            $table->foreignUuid('confirmed_by')
                ->nullable()
                ->constrained('employees')
                ->nullOnDelete();

            $table->text('completion_notes')->nullable();
            $table->string('completion_photo_path')->nullable();
            $table->text('failure_reason')->nullable();

            $table->timestamps();

            $table->index('status');
            $table->index('funeral_case_id');
            $table->index('driver_id');
            $table->index('vehicle_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interment_assignments');
    }
};
