<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Adds fields to track reinstatement history, consecutive overdue months,
     * first inactivation date, reinstatement date, lapse date, and lapse reason
     * on the client_package_details table, plus a reinstatement_histories table.
     */
    public function up(): void
    {
        Schema::table('client_package_details', function (Blueprint $table) {
            $table->boolean('reinstatement_used')->default(false)->after('payment_status');
            $table->integer('consecutive_overdue_months')->default(0)->after('reinstatement_used');
            $table->timestamp('first_inactivation_date')->nullable()->after('consecutive_overdue_months');
            $table->timestamp('reinstatement_date')->nullable()->after('first_inactivation_date');
            $table->timestamp('lapse_date')->nullable()->after('reinstatement_date');
            $table->string('lapse_reason')->nullable()->after('lapse_date');
        });

        Schema::create('reinstatement_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_package_detail_id')->constrained()->cascadeOnDelete();
            $table->timestamp('reinstated_at')->useCurrent();
            $table->string('reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reinstatement_histories');

        Schema::table('client_package_details', function (Blueprint $table) {
            $table->dropColumn([
                'reinstatement_used',
                'consecutive_overdue_months',
                'first_inactivation_date',
                'reinstatement_date',
                'lapse_date',
                'lapse_reason',
            ]);
        });
    }
};
