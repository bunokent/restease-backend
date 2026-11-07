<?php

namespace App\Console\Commands;

use App\Actions\AccrueBatchMonthlyInterest;
use App\Models\PaymentBatch;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Charge monthly late interest on overdue payment batches.
 *
 * The per-batch maths and the overdue notification both live in
 * {@see AccrueBatchMonthlyInterest}; this command just visits every unpaid
 * batch. It runs daily, so a missed run is caught up on the next pass without
 * double charging.
 */
class AccrueLateInterest extends Command
{
    protected $signature = 'batches:accrue-late-interest {--date= : Accrue up to this date (Y-m-d); defaults to today}';

    protected $description = 'Apply monthly late interest to overdue payment batches';

    public function handle(AccrueBatchMonthlyInterest $accrue): int
    {
        $today = $this->option('date')
            ? Carbon::parse($this->option('date'))->startOfDay()
            : Carbon::today();

        $batches = PaymentBatch::with('supplier')
            ->whereNotNull('interest_start_date')
            ->whereNotNull('late_rate_percent')
            ->where('late_rate_percent', '>', 0)
            ->where('status', '!=', 'paid')
            ->get();

        $charged = 0;

        foreach ($batches as $batch) {
            $result = $accrue->execute($batch, $today);

            if ($result['months'] > 0) {
                $charged++;
            }
        }

        $this->info("Late interest accrued for {$charged} batch(es).");

        return self::SUCCESS;
    }
}
