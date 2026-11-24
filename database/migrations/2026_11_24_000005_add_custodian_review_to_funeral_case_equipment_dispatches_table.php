<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('funeral_case_equipment_dispatches', function (Blueprint $table) {
            $table->text('custodian_feedback')->nullable()->after('client_request_id');
            $table->foreignUuid('reviewed_by')->nullable()->constrained('employees')->nullOnDelete()->after('custodian_feedback');
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
        });
    }

    public function down(): void
    {
        Schema::table('funeral_case_equipment_dispatches', function (Blueprint $table) {
            $table->dropColumn(['custodian_feedback', 'reviewed_by', 'reviewed_at']);
        });
    }
};
