<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('casket_inventory_logs', function (Blueprint $table) {
            // PostgreSQL doesn't like ->after(), so we leave it out
            $table->string('image_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('casket_inventory_logs', function (Blueprint $table) {
            $table->dropColumn('image_path');
        });
    }
};
