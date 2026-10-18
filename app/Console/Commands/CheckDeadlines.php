<?php

namespace App\Console\Commands;

use App\Models\ManufacturedCasket;
use App\Models\Notification;
use Carbon\Carbon;
use Illuminate\Console\Command;

class CheckDeadlines extends Command
{
    protected $signature = 'manufacturing:check-deadlines';

    protected $description = 'Notify workers about caskets nearing or past their deadline';

    public function handle(): int
    {
        $activeStatuses = [
            ManufacturedCasket::STATUS_PENDING,
            ManufacturedCasket::STATUS_CARPENTER_ACCEPTED,
            ManufacturedCasket::STATUS_CARPENTED,
            ManufacturedCasket::STATUS_PAINTER_ACCEPTED,
            ManufacturedCasket::STATUS_PAINTED,
            ManufacturedCasket::STATUS_DESIGNER_ACCEPTED,
        ];

        $caskets = ManufacturedCasket::with(['casketRequest.casket', 'carpenter', 'painter', 'designer'])
            ->whereIn('status', $activeStatuses)
            ->get();

        $now = Carbon::now();
        $nearCount = 0;
        $overdueCount = 0;

        foreach ($caskets as $mc) {
            $deadline = $mc->casketRequest?->deadline;
            if (! $deadline) {
                continue;
            }

            $deadline = Carbon::parse($deadline);
            $hoursLeft = $now->diffInHours($deadline, false);

            // Determine who is currently responsible
            $assignee = match ($mc->status) {
                ManufacturedCasket::STATUS_PENDING,
                ManufacturedCasket::STATUS_CARPENTER_ACCEPTED => $mc->carpenter,
                ManufacturedCasket::STATUS_CARPENTED,
                ManufacturedCasket::STATUS_PAINTER_ACCEPTED => $mc->painter,
                ManufacturedCasket::STATUS_PAINTED,
                ManufacturedCasket::STATUS_DESIGNER_ACCEPTED => $mc->designer,
                default => null,
            };

            $user = $assignee?->user;
            if (! $user) {
                continue;
            }

            $casketName = $this->getCasketName($mc->casketRequest?->casket);
            $serial = $mc->serial_num;

            // Overdue
            if ($hoursLeft < 0) {
                Notification::create([
                    'user_id' => $user->id,
                    'type' => 'job_status_changed',
                    'title' => 'Job is overdue',
                    'message' => "{$serial} ({$casketName}) is overdue since {$deadline->format('M d, Y')}.",
                    'link' => null,
                    'is_read' => false,
                ]);
                $overdueCount++;

                continue;
            }

            // Approaching (within 24h)
            if ($hoursLeft <= 24) {
                Notification::create([
                    'user_id' => $user->id,
                    'type' => 'general',
                    'title' => 'Deadline approaching',
                    'message' => "{$serial} ({$casketName}) is due in {$hoursLeft} hour(s).",
                    'link' => null,
                    'is_read' => false,
                ]);
                $nearCount++;
            }
        }

        $this->info("Deadline check complete. Near: {$nearCount}, Overdue: {$overdueCount}");

        return self::SUCCESS;
    }

    private function getCasketName($casket): string
    {
        if (! $casket) {
            return 'Casket';
        }
        $parts = array_filter([$casket->color ?? null, $casket->type ?? null]);
        $name = trim(implode(' ', $parts));

        return $name !== '' ? "{$name} Casket" : 'Casket';
    }
}
