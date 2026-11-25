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
 * Custodian roles once per day per item with a link straight to the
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
     * admins + custodians. Items still out are picked up again tomorrow.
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

        foreach ($dispatches as $dispatch) {
            $this->notifyRecipients($dispatch, $recipients, $maxDays);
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
     * Admins and Property Custodians are the only recipients of these alerts.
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
                ]);
            })
            ->with('roles')
            ->get();
    }

    /**
     * @param  Collection<int, User>  $recipients
     */
    private function notifyRecipients(
        FuneralCaseEquipmentDispatch $dispatch,
        Collection $recipients,
        int $maxDays
    ): void {
        $case = $dispatch->funeralCase;
        $caseNumber = $case?->case_number ?? 'the case';
        $itemName = $dispatch->itemDetail?->item?->name ?? 'Wake equipment';
        $daysOut = $dispatch->dispatched_at->diffInDays(CarbonImmutable::now());

        $title = 'Overdue Wake Item — '.$caseNumber;
        $message = 'Wake item "'.$itemName.'" for case '.$caseNumber
            .' has been out for '.$daysOut.' days (limit: '.$maxDays
            .'). It has not been fully returned — please check the case and record its return.';

        foreach ($recipients as $recipient) {
            Notification::create([
                'user_id' => $recipient->id,
                'type' => self::TYPE,
                'title' => $title,
                'message' => $message,
                'link' => $this->wakeScheduleLink($recipient, (string) $dispatch->funeral_case_id),
                'is_read' => false,
            ]);
        }
    }

    /**
     * Build the role-specific URL to the wake-schedule details page for the
     * case. Both roles land on the same schedule view, under their own route.
     */
    private function wakeScheduleLink(User $user, string $caseId): string
    {
        $role = strtolower((string) $user->active_role);

        if (! in_array($role, [RoleName::Admin->value, RoleName::PropertyCustodian->value], true)) {
            $role = $user->roles->contains('name', RoleName::Admin->value)
                ? RoleName::Admin->value
                : RoleName::PropertyCustodian->value;
        }

        $prefix = $role === RoleName::PropertyCustodian->value ? 'pc' : 'admin';

        return '/'.$prefix.'/wake-schedule/'.$caseId;
    }
}
