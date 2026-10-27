<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The casket a package is actually delivered with. It is empty for
     * packages that still carry the casket included in the service package;
     * it is set when the casket is upgraded while filing a case.
     */
    public function up(): void
    {
        Schema::table('client_packages', function (Blueprint $table) {
            $table->foreignId('casket_id')
                ->nullable()
                ->constrained('caskets')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('client_packages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('casket_id');
        });
    }
};
