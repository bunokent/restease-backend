<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manufactured_caskets', function (Blueprint $table) {
            $table->string('carpenter_image_path')->nullable();
            $table->string('painter_image_path')->nullable();
            $table->string('designer_image_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('manufactured_caskets', function (Blueprint $table) {
            $table->dropColumn([
                'carpenter_image_path', 
                'painter_image_path', 
                'designer_image_path'
            ]);
        });
    }
};