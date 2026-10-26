<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('request_items', function (Blueprint $table) {
            $table->foreignId('casket_request_id')
                ->nullable()
                ->after('item_detail_id')
                ->constrained('casket_requests')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('request_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('casket_request_id');
        });
    }
};
