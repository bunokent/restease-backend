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
        Schema::table('deceased_profiles', function (Blueprint $table) {
            // The embalmer assigned to care for this deceased. One embalmer
            // may be assigned to many deceased profiles simultaneously.
            $table->foreignUuid('embalmer_id')
                ->nullable()
                ->constrained('employees')
                ->nullOnDelete()
                ->after('client_id');

            // pending -> completed. When completed, re-assignment is blocked.
            $table->enum('embalming_status', ['pending', 'completed'])
                ->default('pending')
                ->after('embalmer_id');

            // Timestamp when embalming was marked completed
            $table->timestamp('completed_at')->nullable()->after('embalming_status');

            $table->index('embalmer_id');
            $table->index('embalming_status');
            $table->index('completed_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('deceased_profiles', function (Blueprint $table) {
            $table->dropIndex(['embalmer_id']);
            $table->dropIndex(['embalming_status']);
            $table->dropForeign(['embalmer_id']);
            $table->dropColumn(['embalmer_id', 'embalming_status']);
        });
    }
};
