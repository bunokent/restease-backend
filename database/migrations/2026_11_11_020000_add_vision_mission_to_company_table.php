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
        Schema::table('company', function (Blueprint $table) {
            if (! Schema::hasColumn('company', 'vision')) {
                $table->string('vision')->after('accent_color');
            }
            if (! Schema::hasColumn('company', 'mission')) {
                $table->string('mission')->after('vision');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('company', function (Blueprint $table) {
            if (Schema::hasColumn('company', 'vision')) {
                $table->dropColumn('vision');
            }
            if (Schema::hasColumn('company', 'mission')) {
                $table->dropColumn('mission');
            }
        });
    }
};
