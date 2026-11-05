<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Simplifies the cash request workflow to:
 *
 *   pending -> awaiting_disbursement|awaiting_payment|awaiting_release
 *           -> completed
 *
 * Recording the release details generates the downloadable PDF form — which
 * now carries the employee's e-signature — and closes the request, so the
 * intermediate `form_generated` / `awaiting_signed_form` statuses and the
 * signature hand-off columns are no longer needed.
 */
return new class extends Migration
{
    /** @var array<string, array<int, string>> */
    private array $tables = [
        'cash_disbursement_requests' => [
            'pending',
            'approved',
            'awaiting_disbursement',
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
            'completed',
            'paid',
            'returned',
            'rejected',
            'cancelled',
        ],
        'cash_advance_requests' => [
            'pending',
            'approved',
            'awaiting_release',
            'completed',
            'released',
            'returned',
            'rejected',
            'cancelled',
        ],
    ];

    public function up(): void
    {
        foreach ($this->tables as $table => $statuses) {
            // Requests still on a removed status were already released and only
            // awaited the signed form — close them as completed.
            DB::table($table)
                ->whereIn('status', ['form_generated', 'awaiting_signed_form'])
                ->update([
                    'status' => 'completed',
                    'completed_at' => DB::raw('COALESCE(completed_at, updated_at, created_at)'),
                ]);

            $this->replaceStatusConstraint($table, $statuses);

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropColumn(['awaiting_signature_at', 'signed_at']);
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table => $statuses) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->timestamp('awaiting_signature_at')->nullable();
                $blueprint->timestamp('signed_at')->nullable();
            });

            $this->replaceStatusConstraint($table, [
                ...$statuses,
                'form_generated',
                'awaiting_signed_form',
            ]);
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
