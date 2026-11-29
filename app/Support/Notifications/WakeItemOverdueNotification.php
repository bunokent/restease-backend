<?php

namespace App\Support\Notifications;

use App\Enums\RoleName;
use App\Models\FuneralCaseEquipmentDispatch;
use App\Models\Notification;
use App\Models\SystemSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Detects wake equipment that was lent to a funeral case but never came back
 * within the configured day limit, and alerts the Admin and Property
 * Custodian roles once per day per case with a link straight to the
 * wake-schedule details page.
 *
 * The limit lives in system settings so it can be tuned without a deploy.
 * A per-dispatch "last notified on" marker means a still-out item is
 * re-alerted on each later daily run, but not twice on the same day.
 */
class WakeItemOverdueNotification
{
    public const SETTING_KEY = 'wake_items_max_days';

    public const DEFAULT_MAX_DAYS = 40;

    public const TYPE = 'wake_items_overdue';

    /**
     * Flag every overdue wake item not yet alerted today, then notify
     * admins + custodians once per case. Items still out are picked up again
     * tomorrow.
     *
     * @return int the number of dispatches that were flagged
     */
    public function notifyOverdue(): int
    {
        $now = CarbonImmutable::now();
        $maxDays = self::maxDays();
        $cutoff = $now->subDays($maxDays)->toDateTimeString();
        $startOfToday = $now->startOfDay()->toDateTimeString();

        $dispatches = FuneralCaseEquipmentDispatch::query()
            ->with(['funeralCase', 'itemDetail.item'])
            ->whereHas('itemDetail.item', function ($query) {
                $query->where('is_wake_item', true);
            })
            ->whereIn('status', [
                FuneralCaseEquipmentDispatch::STATUS_DISPATCHED,
                FuneralCaseEquipmentDispatch::STATUS_PARTIALLY_RETURNED,
            ])
            ->whereNotNull('dispatched_at')
            ->where('dispatched_at', '<=', $cutoff)
            // Never notified, or last alerted before today: eligible again.
            // Already alerted today: skip until the next daily run.
            ->where(function ($query) use ($startOfToday) {
                $query->whereNull('wake_overdue_notified_at')
                    ->orWhere('wake_overdue_notified_at', '<', $startOfToday);
            })
            ->get();

        if ($dispatches->isEmpty()) {
            return 0;
        }

        $recipients = $this->recipients();

        // Group by case so we send one notification per case (not per item).
        $byCase = $dispatches->groupBy('funeral_case_id');

        foreach ($byCase as $caseDispatches) {
            $this->notifyCase($caseDispatches, $recipients, $maxDays);
        }

        // Record today's alert after notifying so a failed run can retry the
        // same batch without creating duplicates within the same day.
        FuneralCaseEquipmentDispatch::query()
            ->whereIn('id', $dispatches->pluck('id')->all())
            ->update(['wake_overdue_notified_at' => CarbonImmutable::now()]);

        return $dispatches->count();
    }

    /**
     * Clear the "already notified today" marker so items are re-evaluated
     * against a new day limit. Called when the setting is changed by an admin.
     */
    public function resetNotifiedFlags(): void
    {
        FuneralCaseEquipmentDispatch::query()
            ->whereNotNull('wake_overdue_notified_at')
            ->update(['wake_overdue_notified_at' => null]);
    }

    /**
     * The configured limit, always a positive whole number (default 40).
     */
    public static function maxDays(): int
    {
        $value = SystemSetting::get(self::SETTING_KEY, self::DEFAULT_MAX_DAYS);

        return max(1, (int) $value);
    }

    /**
     * Admins, Property Custodians, and Frontdesk staff receive these alerts.
     *
     * @return Collection<int, User>
     */
    private function recipients(): Collection
    {
        return User::query()
            ->whereHas('roles', function ($query) {
                $query->whereIn('name', [
                    RoleName::Admin->value,
                    RoleName::PropertyCustodian->value,
                    RoleName::Frontdesk->value,
                ]);
            })
            ->with('roles')
            ->get();
    }

    /**
     * Send one notification per recipient role for a single case that has one
     * or more overdue wake items.
     *
     * @param  Collection<int, FuneralCaseEquipmentDispatch>  $dispatches
     * @param  Collection<int, User>  $recipients
     */
    private function notifyCase(
        Collection $dispatches,
        Collection $recipients,
        int $maxDays
    ): void {
        $case = $dispatches->first()->funeralCase;
        $caseNumber = $case?->case_number ?? 'the case';

        // Unique item names across all overdue dispatches for this case.
        $itemNames = $dispatches
            ->map(fn ($d) => $d->itemDetail?->item?->name ?? 'Wake equipment')
            ->unique()
            ->values()
            ->all();

        $itemList = count($itemNames) === 1
            ? '"'.$itemNames[0].'"'
            : implode(', ', array_map(fn ($n) => '"'.$n.'"', $itemNames));

        // Worst-case days out across all overdue items for this case.
        $daysOut = $dispatches->map(fn ($d) => $d->dispatched_at->diffInDays(CarbonImmutable::now()))->max();

        $title = count($itemNames) === 1
            ? 'Overdue Wake Item — '.$caseNumber
            : 'Overdue Wake Items — '.$caseNumber;

        $message = 'Wake item(s) '.$itemList.' for case '.$caseNumber
            .' have been out for up to '.$daysOut.' days (limit: '.$maxDays
            .'). They have not been fully returned — please check the case and record their return.';

        foreach ($recipients as $recipient) {
            Notification::create([
                'user_id' => $recipient->id,
                'type' => self::TYPE,
                'title' => $title,
                'message' => $message,
                'link' => $this->wakeScheduleLink($recipient, (string) $dispatches->first()->funeral_case_id),
                'is_read' => false,
            ]);
        }
    }

    /**
     * Build the role-specific URL to the wake-schedule details page for the
     * case. Each recipient role lands on its own route prefix.
     */
    private function wakeScheduleLink(User $user, string $caseId): string
    {
        $role = strtolower((string) $user->active_role);

        return match ($role) {
            RoleName::Admin->value => '/admin/wake-schedule/'.$caseId,
            RoleName::PropertyCustodian->value => '/pc/wake-schedule/'.$caseId,
            RoleName::Frontdesk->value => '/frontdesk/wake-schedule/'.$caseId,
            default => '/pc/wake-schedule/'.$caseId,
        };
    }
}
