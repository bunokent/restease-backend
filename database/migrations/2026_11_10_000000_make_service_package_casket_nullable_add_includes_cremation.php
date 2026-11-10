<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * A cremation-only service package carries no casket, so `casket_id`
     * becomes nullable. An explicit `includes_cremation` flag records
     * whether the package covers cremation — this flag, not a null
     * `casket_id`, is the source of truth.
     */
    public function up(): void
    {
        Schema::table('service_packages', function (Blueprint $table) {
            $table->foreignId('casket_id')
                ->nullable()
                ->change();

            $table->boolean('includes_cremation')
                ->default(false)
                ->after('casket_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('service_packages', function (Blueprint $table) {
            $table->dropColumn('includes_cremation');
            $table->foreignId('casket_id')
                ->nullable(false)
                ->change();
        });
    }
};
