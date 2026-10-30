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
        Schema::create('pay_rates', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignId('role_id')
                ->constrained('roles')
                ->cascadeOnDelete();

            // Manufacturing roles (carpenter / painter / designer) are paid per
            // casket, so each rate is tied to the casket it applies to. A null
            // casket marks a role-wide rate (drivers, paid per hour).
            $table->foreignId('casket_id')
                ->nullable()
                ->constrained('caskets')
                ->cascadeOnDelete();

            $table->decimal('day_rate', 12, 2);              // standard / flat rate
            $table->decimal('night_rate', 12, 2)->nullable(); // null = flat-rate role, no shift differential

            $table->date('effective_from');
            $table->date('effective_to')->nullable();

            $table->foreignUuid('created_by')->nullable()->constrained('employees')->nullOnDelete();
            $table->timestamps();

            $table->index(['role_id', 'casket_id', 'effective_from']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pay_rates');
    }
};
