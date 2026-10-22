<?php

declare(strict_types=1);

namespace App\Http\Controllers\Manufacturing\Concerns;

use App\Models\Casket;
use App\Models\Employee;
use App\Models\Notification;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;

trait HandlesManufacturing
{
    private function getCasketName(?Casket $casket): string
    {
        if (! $casket) {
            return 'Casket';
        }
        $parts = array_filter([$casket->color ?? null, $casket->type ?? null]);
        $name = trim(implode(' ', $parts));

        return $name !== '' ? "{$name} Casket" : 'Casket';
    }

    private function notifyUser(?User $user, string $type, string $title, string $message, ?string $link = null): void
    {
        if (! $user) {
            return;
        }
        Notification::create([
            'user_id' => $user->id,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'link' => $link,
            'is_read' => false,
        ]);
    }

    private function notifyCarpenters(string $serialNumber, string $casketName): void
    {
        $carpenters = User::whereHas('roles', fn ($r) => $r->where('name', 'carpenter'))->get();
        foreach ($carpenters as $carpenter) {
            $this->notifyUser($carpenter, 'job_assigned', 'New job available', "A new casket ({$serialNumber} - {$casketName}) is available to build.", '/carpenter/job-orders');
        }
    }

    private function notifySpecificWorker(string $role, string $employeeId, string $serialNumber, string $casketName): void
    {
        $user = User::whereHas('employee', fn ($q) => $q->where('id', $employeeId))->first();
        if (! $user) {
            return;
        }
        $this->notifyUser($user, 'job_assigned', 'New casket assigned to you', "You have been assigned to {$serialNumber} ({$casketName}).", "/{$role}/job-orders");
    }

    private function notifyPainters(string $serialNumber, string $casketName, ?string $specificPainterId = null): void
    {
        $recipients = $specificPainterId
            ? User::whereHas('employee', fn ($q) => $q->where('id', $specificPainterId))->get()
            : User::whereHas('roles', fn ($r) => $r->where('name', 'painter'))->get();

        foreach ($recipients as $painter) {
            $this->notifyUser($painter, 'job_assigned', 'Casket ready for painting', "{$serialNumber} ({$casketName}) has been carpented and is ready for paint.", '/painter/job-orders');
        }
    }

    private function notifyDesigners(string $serialNumber, string $casketName, ?string $specificDesignerId = null): void
    {
        $recipients = $specificDesignerId
            ? User::whereHas('employee', fn ($q) => $q->where('id', $specificDesignerId))->get()
            : User::whereHas('roles', fn ($r) => $r->where('name', 'designer'))->get();

        foreach ($recipients as $designer) {
            $this->notifyUser($designer, 'job_assigned', 'Casket ready for design', "{$serialNumber} ({$casketName}) has been painted and is ready for design.", '/designer/job-orders');
        }
    }

    private function notifyAdmins(string $title, string $message, ?string $link = null): void
    {
        $admins = User::whereHas('roles', fn ($r) => $r->where('name', 'admin'))->get();
        foreach ($admins as $admin) {
            $this->notifyUser($admin, 'job_status_changed', $title, $message, $link);
        }
    }

    private function userFromEmployee(?Employee $employee): ?User
    {
        if (! $employee) {
            return null;
        }

        return $employee->user ?? User::whereHas('employee', fn ($q) => $q->where('id', $employee->id))->first();
    }

    private function getDateRange(Request $request): array
    {
        $from = $request->query('from');
        $to = $request->query('to');

        if ($from && $to) {
            return [Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay()];
        }

        $now = Carbon::now();
        // ✅ Changed Carbon::SATURDAY to 6 to fix the Intelephense warning
        $daysSinceSaturday = ($now->dayOfWeek - 6 + 7) % 7;
        $weekStart = $now->copy()->subDays($daysSinceSaturday)->startOfDay();
        $weekEnd = $now->copy()->endOfDay();

        return [$weekStart, $weekEnd];
    }
}
