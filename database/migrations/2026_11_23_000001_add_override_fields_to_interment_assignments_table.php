<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('interment_assignments', function (Blueprint $table) {
            $table->text('override_reason')->nullable()->after('failure_reason');
            $table->foreignUuid('overridden_by')
                ->nullable()
                ->after('override_reason')
                ->constrained('employees')
                ->nullOnDelete();
            $table->timestamp('overridden_at')->nullable()->after('overridden_by');
        });
    }

    public function down(): void
    {
        Schema::table('interment_assignments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('overridden_by');
            $table->dropColumn(['override_reason', 'overridden_by', 'overridden_at']);
        });
    }
};
