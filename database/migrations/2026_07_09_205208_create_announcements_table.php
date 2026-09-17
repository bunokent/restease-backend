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
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();

            $table->string('title');
            $table->text('content');
            $table->enum('type', ['general', 'special_offer', 'update', 'event'])
                ->default('general');

            $table->timestamp('publish_date');
            $table->timestamp('expiry_date');

            $table->enum('status', ['draft', 'active', 'archived'])
                ->default('draft');
            $table->boolean('is_global')->default(false);
            $table->boolean('is_pinned')->default(false);

            $table->timestamps();
        });

        Schema::create('announcement_roles', function (Blueprint $table) {
            $table->foreignId('announcement_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('role_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->primary(['announcement_id', 'role_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('announcements');
    }
};
