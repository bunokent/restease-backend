<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Extends the cash disbursement / reimbursement workflow:
 *
 *   pending -> awaiting_disbursement|awaiting_payment -> form_generated
 *           -> awaiting_signed_form -> completed
 *
 * The admin records the release details (which generates the PDF form), hands
 * the form to the employee for signature, then marks the transaction complete.
 * Requests can also be returned to the employee for correction.
 */
return new class extends Migration
{
    private array $tables = [
        'cash_disbursement_requests' => [
            'pending',
            'approved',
            'awaiting_disbursement',
            'form_generated',
            'awaiting_signed_form',
            'completed',
            'disbursed',
            'returned',
            'rejected',
            'cancelled',
        ],
        'cash_reimbursement_requests' => [
            'pending',
            'approved',
            'awaiting_payment',
            'form_generated',
            'awaiting_signed_form',
            'completed',
            'paid',
            'returned',
            'rejected',
            'cancelled',
        ],
    ];

    public function up(): void
    {
        foreach ($this->tables as $table => $statuses) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->text('return_reason')->nullable()->after('rejection_reason');
                $blueprint->timestamp('returned_at')->nullable()->after('return_reason');

                $blueprint->timestamp('form_generated_at')->nullable()->after('returned_at');
                $blueprint->foreignUuid('form_generated_by')->nullable()->after('form_generated_at')
                    ->constrained('employees')->nullOnDelete();
                $blueprint->timestamp('awaiting_signature_at')->nullable()->after('form_generated_by');
                $blueprint->timestamp('signed_at')->nullable()->after('awaiting_signature_at');

                $blueprint->timestamp('completed_at')->nullable()->after('signed_at');
                $blueprint->foreignUuid('completed_by')->nullable()->after('completed_at')
                    ->constrained('employees')->nullOnDelete();
            });

            $this->replaceStatusConstraint($table, $statuses);
        }

        // The admin records the method actually used to pay a reimbursement,
        // mirroring the disbursement workflow.
        Schema::table('cash_reimbursement_requests', function (Blueprint $blueprint) {
            $blueprint->string('actual_payment_method')->nullable()->after('payment_reference_number');
        });
    }

    public function down(): void
    {
        Schema::table('cash_reimbursement_requests', function (Blueprint $blueprint) {
            $blueprint->dropColumn('actual_payment_method');
        });

        foreach ($this->tables as $table => $statuses) {
            $this->replaceStatusConstraint(
                $table,
                array_values(array_diff($statuses, [
                    'awaiting_disbursement',
                    'awaiting_payment',
                    'form_generated',
                    'awaiting_signed_form',
                    'completed',
                    'returned',
                ]))
            );

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropConstrainedForeignId('form_generated_by');
                $blueprint->dropConstrainedForeignId('completed_by');
                $blueprint->dropColumn([
                    'return_reason',
                    'returned_at',
                    'form_generated_at',
                    'awaiting_signature_at',
                    'signed_at',
                    'completed_at',
                ]);
            });
        }
    }

    private function replaceStatusConstraint(string $table, array $statuses): void
    {
        // Laravel renders `enum` as varchar + a check constraint on PostgreSQL.
        // SQLite (used by the test suite) has no ALTER ... DROP CONSTRAINT, and
        // its column-level check is already rebuilt with the table.
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        $constraint = "{$table}_status_check";
        $list = implode(', ', array_map(fn (string $status) => "'{$status}'", $statuses));

        DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$constraint}");
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$constraint} CHECK (status IN ({$list}))");
    }
};
