<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Turns the legacy single-row `job_fulfillments` table (price + provider)
     * into a full fulfillment record: fulfillment number, service description,
     * provider type (internal employee or external), service date, quantity,
     * unit price, total cost, status, and remarks.
     */
    public function up(): void
    {
        Schema::table('job_fulfillments', function (Blueprint $table) {
            $table->string('fulfillment_number', 40)->nullable()->after('job_request_id');
            $table->string('service_description')->nullable()->after('fulfillment_number');
            $table->string('provider_type', 20)->default('external')->after('service_description');
            $table->foreignUuid('provider_employee_id')->nullable()->after('provider_type')
                ->constrained('employees')
                ->nullOnDelete();
            $table->date('service_date')->nullable()->after('provider_employee_id');
            $table->unsignedInteger('quantity')->default(1)->after('service_date');
            $table->decimal('unit_price', 15, 2)->nullable()->after('quantity');
            $table->decimal('estimated_cost', 15, 2)->nullable()->after('unit_price');
            $table->decimal('total_cost', 15, 2)->nullable()->after('estimated_cost');
            $table->string('cost_adjustment_reason', 1000)->nullable()->after('total_cost');
            $table->foreignUuid('cost_adjusted_by')->nullable()->after('cost_adjustment_reason')
                ->constrained('employees')
                ->nullOnDelete();
            $table->string('status', 30)->default('completed')->after('cost_adjusted_by');
            $table->text('remarks')->nullable()->after('status');
            $table->foreignUuid('created_by')->nullable()->after('remarks')
                ->constrained('employees')
                ->nullOnDelete();
            $table->timestamp('completed_at')->nullable()->after('created_by');

            // Legacy rows recorded a single agreed price; keep it as the cost.
            $table->decimal('price', 15, 2)->nullable()->change();
        });

        $this->backfill();
    }

    /**
     * Carry the legacy price/provider data into the reworked columns.
     */
    private function backfill(): void
    {
        $rows = DB::table('job_fulfillments')->orderBy('id')->get();
        $sequence = 1;

        foreach ($rows as $row) {
            DB::table('job_fulfillments')->where('id', $row->id)->update([
                'fulfillment_number' => 'FUL-'.now()->year.'-'.Str::padLeft((string) $sequence, 5, '0'),
                'service_description' => DB::table('job_requests')->where('id', $row->job_request_id)->value('description'),
                'provider_type' => 'external',
                'quantity' => 1,
                'unit_price' => $row->price,
                'estimated_cost' => $row->price,
                'total_cost' => $row->price,
                'status' => 'completed',
                'completed_at' => now(),
            ]);

            $sequence++;
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('job_fulfillments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('cost_adjusted_by');
            $table->dropConstrainedForeignId('provider_employee_id');
            $table->dropColumn([
                'fulfillment_number',
                'service_description',
                'provider_type',
                'service_date',
                'quantity',
                'unit_price',
                'estimated_cost',
                'total_cost',
                'cost_adjustment_reason',
                'status',
                'remarks',
                'completed_at',
            ]);
        });
    }
};
