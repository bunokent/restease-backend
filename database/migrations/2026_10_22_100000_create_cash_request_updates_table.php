<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit trail for the cash disbursement / reimbursement requests.
 *
 * Every entry records what happened to a request, who did it and which fields
 * changed, so the admin and the requester can follow the same trail — the
 * way item requests keep their per-item update history.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('cash_request_updates', function (Blueprint $table) {
            $table->id();
            // Morph columns: the trail is shared by both cash request tables.
            $table->string('requestable_type', 60);
            $table->uuid('requestable_id');
            $table->foreignUuid('edited_by')->nullable()->constrained('employees')->nullOnDelete();

            // created | updated | returned | resubmitted | cancelled
            $table->string('action', 30)->default('updated');
            $table->string('status', 30)->nullable();
            // List of { field, label, from, to } entries describing the change.
            $table->json('changes')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['requestable_type', 'requestable_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cash_request_updates');
    }
};
