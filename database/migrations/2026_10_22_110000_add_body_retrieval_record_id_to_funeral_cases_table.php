<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Connects a funeral case to the body retrieval record it was filed from.
     *
     * The retrieval record owns the deceased profile, so a case is always
     * created against a profile that already exists. Keeping the pointer on
     * the case makes the link explicit and stops one retrieval from being
     * reused for two cases.
     */
    public function up(): void
    {
        Schema::table('funeral_cases', function (Blueprint $table) {
            $table->foreignUuid('body_retrieval_record_id')
                ->nullable()
                ->unique()
                ->constrained('body_retrieval_records')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('funeral_cases', function (Blueprint $table) {
            $table->dropUnique(['body_retrieval_record_id']);
            $table->dropConstrainedForeignId('body_retrieval_record_id');
        });
    }
};
