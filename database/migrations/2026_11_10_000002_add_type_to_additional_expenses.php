<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Classifies each additional expense so a cremation charge can be
     * distinguished from other case-level charges. Used to enforce that
     * a cremation additional expense is recorded when the package does
     * not include cremation.
     */
    public function up(): void
    {
        Schema::table('additional_expenses', function (Blueprint $table) {
            $table->enum('type', ['cremation', 'other'])
                ->default('other')
                ->after('description');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('additional_expenses', function (Blueprint $table) {
            $table->dropColumn('type');
        });
    }
};
