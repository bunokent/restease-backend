<?php

namespace App\Support\Notifications;

use App\Enums\RoleName;
use App\Models\CashDisbursementRequest;
use App\Models\Employee;
use App\Models\Notification;
use App\Models\User;

/**
 * Cash disbursement notification rules.
 *
 * A freshly filed request is surfaced to the admins (for review) plus the
 * department that owns it — the property custodian for purchase-order requests,
 * HR for payroll and generic requests — never both. Workflow decisions are sent
 * back to the requester. Wired up from AppServiceProvider via the
 * CashDisbursementRequest model events.
 */
class CashDisbursementNotification
{
    /**
     * A request was created -> alert its reviewers (except the requester).
     *
     * Routing follows what the request pays for, so each department only sees
     * its own work: a purchase-order disbursement is the property custodian's
     * business and must not reach HR, while a payroll disbursement belongs to
     * HR and must not reach the property custodian. Admins always review.
     */
    public function notifyCreated(CashDisbursementRequest $request): void
    {
        $requesterUserId = Employee::find($request->employee_id)?->user_id;

        $roles = [RoleName::Admin->value];

        if ($request->purchase_order_id) {
            // Raised to pay a purchase order — property custodian territory.
            $roles[] = RoleName::PropertyCustodian->value;
        } else {
            // Payroll periods and generic requests are HR's to handle.
            $roles[] = RoleName::HRPersonnel->value;
        }

        $recipients = User::whereHas('roles', function ($query) use ($roles) {
            $query->whereIn('name', $roles);
        })->get();

        foreach ($recipients as $user) {
            if ($user->id === $requesterUserId) {
                continue;
            }

            Notification::create([
                'user_id' => $user->id,
                'type' => 'cash_disbursement',
                'title' => 'New Cash Disbursement Request',
                'message' => "Request {$request->request_number} is pending review.",
                'link' => $this->linkFor($user, $request),
                'is_read' => false,
            ]);
        }
    }

    /**
     * A request moved through the workflow -> alert its requester.
     */
    public function notifyUpdated(CashDisbursementRequest $request): void
    {
        if (! $request->wasChanged('status')) {
            return;
        }

        $statusMap = [
            'awaiting_disbursement' => ['request_approved', 'Your cash disbursement was approved', "Request {$request->request_number} is approved and awaiting disbursement."],
            'rejected' => ['request_declined', 'Your cash disbursement was rejected', "Request {$request->request_number} was rejected."],
            'returned' => ['request_declined', 'Your cash disbursement needs correction', "Request {$request->request_number} was returned for correction."],
            'form_generated' => ['request_approved', 'Your disbursement form is ready', "The form for {$request->request_number} is ready for download and signature."],
            'completed' => ['request_completed', 'Your cash disbursement is completed', "Request {$request->request_number} has been fully completed."],
        ];

        if (! isset($statusMap[$request->status])) {
            return;
        }

        $employee = Employee::find($request->employee_id);
        $user = $employee?->user_id ? User::find($employee->user_id) : null;

        if ($user === null) {
            return;
        }

        [$type, $title, $message] = $statusMap[$request->status];

        Notification::create([
            'user_id' => $user->id,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'link' => $this->linkFor($user, $request),
            'is_read' => false,
        ]);
    }

    /**
     * Where a recipient should land for this request:
     *  - HR follows the payroll period when the request settles one (the cash
     *    disbursements live inside the period), otherwise HR's cash page,
     *  - admins go to the processing workspace,
     *  - everyone else to their request portal.
     */
    private function linkFor(User $user, CashDisbursementRequest $request): ?string
    {
        $role = $this->resolveRole($user);

        if ($role === RoleName::HRPersonnel->value) {
            return $request->payroll_period_id
                ? "/hr/payroll/{$request->payroll_period_id}"
                : '/hr/cash_advance';
        }

        if ($role === RoleName::Admin->value) {
            return "/admin/cash-requests/disbursement/{$request->id}";
        }

        // No usable role — leave the notification unlinked rather than broken.
        if ($role === '') {
            return null;
        }

        // A disbursement raised from a purchase order lives inside that
        // order's details page, so send the requester (property custodian)
        // there instead of the generic request portal.
        if ($request->purchase_order_id) {
            $segment = $role === RoleName::PropertyCustodian->value ? 'pc' : $role;

            return "/{$segment}/purchase-orders/{$request->purchase_order_id}";
        }

        return "/{$role}/request?tab=disburse";
    }

    /**
     * The recipient's role, falling back to one they actually hold when their
     * `active_role` is unset (they may not be signed in right now).
     */
    private function resolveRole(User $user): string
    {
        $role = strtolower((string) ($user->active_role ?? ''));

        if ($role !== '') {
            return $role;
        }

        $roles = $user->roles()->pluck('roles.name');

        return strtolower((string) (
            $roles->first(fn ($name) => in_array($name, [
                RoleName::HRPersonnel->value,
                RoleName::Admin->value,
            ], true)) ?? $roles->first() ?? ''
        ));
    }
}
