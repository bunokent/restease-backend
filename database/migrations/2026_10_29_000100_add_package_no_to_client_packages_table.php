<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A human-readable reference for a client package (PKG-YYYY-000001).
     * The number is issued when a package is created.
     */
    public function up(): void
    {
        Schema::table('client_packages', function (Blueprint $table) {
            $table->string('package_no')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('client_packages', function (Blueprint $table) {
            $table->dropUnique(['package_no']);
            $table->dropColumn('package_no');
        });
    }
};
