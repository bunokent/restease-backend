<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Update trail for invoices.
 *
 * An entry is written when an invoice is recorded and whenever its details are
 * edited. The invoice dialog renders this as a collapsible timeline so the
 * property custodian and admins can see who changed what.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('invoice_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignUuid('edited_by')->nullable()->constrained('employees')->nullOnDelete();

            // recorded | updated
            $table->string('action', 30)->default('updated');
            $table->string('status', 30)->nullable();
            // List of { field, label, from, to } entries describing the change.
            $table->json('changes')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['invoice_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoice_updates');
    }
};
