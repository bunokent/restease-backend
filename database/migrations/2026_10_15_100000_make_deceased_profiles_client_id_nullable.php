<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Body retrieval records are created before a client is always known, so a
     * deceased profile can exist without a linked client. Personal fields that
     * may be unavailable at arrival (dob, informant, phone) become nullable too.
     */
    public function up(): void
    {
        Schema::table('deceased_profiles', function (Blueprint $table) {
            $table->dropForeign(['client_id']);
        });

        Schema::table('deceased_profiles', function (Blueprint $table) {
            $table->uuid('client_id')->nullable()->change();
            $table->date('dob')->nullable()->change();
            $table->string('informant_name')->nullable()->change();
            $table->string('phone_number')->nullable()->change();
        });

        Schema::table('deceased_profiles', function (Blueprint $table) {
            $table->foreign('client_id')
                ->references('id')
                ->on('clients')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('deceased_profiles', function (Blueprint $table) {
            $table->dropForeign(['client_id']);
        });

        Schema::table('deceased_profiles', function (Blueprint $table) {
            $table->uuid('client_id')->nullable(false)->change();
            $table->date('dob')->nullable(false)->change();
            $table->string('informant_name')->nullable(false)->change();
            $table->string('phone_number')->nullable(false)->change();
        });

        Schema::table('deceased_profiles', function (Blueprint $table) {
            $table->foreign('client_id')
                ->references('id')
                ->on('clients')
                ->cascadeOnDelete();
        });
    }
};
