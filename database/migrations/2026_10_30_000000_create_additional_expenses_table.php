<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Extra charges raised on a funeral case beyond its service package
     * (e.g. an upgrade or an added service), and whether the client has
     * settled them yet.
     */
    public function up(): void
    {
        Schema::create('additional_expenses', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('funeral_case_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('amount', 10, 2);

            // unpaid | paid
            $table->enum('status', ['unpaid', 'paid'])->default('unpaid');
            $table->timestamp('paid_at')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('additional_expenses');
    }
};
