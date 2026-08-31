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
        Schema::create('schedules', function (Blueprint $table) {
            $table->id();

            // $table->foreignId('case_id')
            //     ->constrained('cases')
            //     ->cascadeOnDelete()
            //     ->nullable(); #NULLABLE SA NI GAB KAY WAP A SI BAI EDY

            $table->string('title');
            $table->text('description')->nullable();

            $table->string('schedule_type');

            $table->dateTime('start_datetime');
            $table->dateTime('end_datetime');

            $table->enum('status', [
                'pending',
                'confirmed',
                'completed',
                'cancelled'
            ])->default('pending');

            $table->foreignUuid('created_by')
                ->nullable()
                ->constrained('employees')
                ->nullOnDelete();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('schedules');
    }
};
