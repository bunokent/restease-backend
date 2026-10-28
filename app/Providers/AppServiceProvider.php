<?php

namespace App\Providers;

use App\Enums\RoleName;
use App\Models\Announcement;
use App\Models\BodyRetrievalRecord;
use App\Models\CashDisbursementRequest;
use App\Models\CashReimbursementRequest;
use App\Models\Client;
use App\Models\Employee;
use App\Models\FuneralCase;
use App\Models\JobFulfillment;
use App\Models\JobRequest;
use App\Models\Notification;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use App\Models\PurchaseOrder;
use App\Models\Request;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Morph map for Cash Requests
        Relation::morphMap([
            'cash_disbursement_request' => CashDisbursementRequest::class,
            'cash_reimbursement_request' => CashReimbursementRequest::class,
        ]);

        // ================================================================
        // HELPER: NOTIFY EMPLOYEE
        // ================================================================
        $notifyEmployee = function ($model, $type, $title, $message, $tab) {
            $employee = Employee::find($model->employee_id);
            $userId = $employee?->user_id;
            if (! $userId) {
                return;
            }

            $user = User::find($userId);
            $role = strtolower($user?->active_role ?? 'carpenter');

            Notification::create([
                'user_id' => $userId,
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'link' => "/{$role}/request?tab={$tab}",
                'is_read' => false,
            ]);
        };

        // ================================================================
        // 1. ITEM REQUESTS (For Employees)
        // ================================================================
        Request::updated(function ($request) use ($notifyEmployee) {
            if (! $request->wasChanged('status')) {
                return;
            }

            $statusMap = [
                'approved' => ['request_approved', 'Your item request was approved', "Item request {$request->request_number} has been approved."],
                'declined' => ['request_declined', 'Your item request was declined', "Item request {$request->request_number} was declined."],
                'disapproved' => ['request_declined', 'Your item request was disapproved', "Item request {$request->request_number} was disapproved."],
                'returned' => ['request_declined', 'Your item request needs correction', "Item request {$request->request_number} was returned for correction."],
                'completed' => ['request_completed', 'Your item request is ready', "Item request {$request->request_number} is completed and ready for pickup."],
            ];

            if (isset($statusMap[$request->status])) {
                [$type, $title, $message] = $statusMap[$request->status];
                $notifyEmployee($request, $type, $title, $message, 'items');
            }
        });

        // ================================================================
        // 2. JOB REQUESTS (For Employees)
        // ================================================================
        JobRequest::updated(function ($request) use ($notifyEmployee) {
            if (! $request->wasChanged('status')) {
                return;
            }

            $shortId = substr((string) $request->id, 0, 8);

            $statusMap = [
                'approved' => ['request_approved', 'Your job request was approved', "Job request #{$shortId} has been approved."],
                'disapproved' => ['request_declined', 'Your job request was disapproved', "Job request #{$shortId} was disapproved."],
                'completed' => ['request_completed', 'Your job request is completed', "Job request #{$shortId} has been verified and completed."],
                'in_progress' => ['request_approved', 'Your job request needs correction', "The proof for job request #{$shortId} was returned for correction."],
                'pending_verification' => ['request_submitted', 'Proof submitted successfully', "Your proof for job request #{$shortId} is awaiting admin verification."],
            ];

            if (isset($statusMap[$request->status])) {
                [$type, $title, $message] = $statusMap[$request->status];
                $notifyEmployee($request, $type, $title, $message, 'jobs');
            }
        });

        // ================================================================
        // 3. CASH DISBURSEMENT REQUESTS (For Employees)
        // ================================================================
        CashDisbursementRequest::updated(function ($request) use ($notifyEmployee) {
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

            if (isset($statusMap[$request->status])) {
                [$type, $title, $message] = $statusMap[$request->status];
                $notifyEmployee($request, $type, $title, $message, 'disburse');
            }
        });

        // ================================================================
        // 4. CASH REIMBURSEMENT REQUESTS (For Employees)
        // ================================================================
        CashReimbursementRequest::updated(function ($request) use ($notifyEmployee) {
            if (! $request->wasChanged('status')) {
                return;
            }

            $statusMap = [
                'awaiting_payment' => ['request_approved', 'Your reimbursement was approved', "Request {$request->reimbursement_number} is approved and awaiting payment."],
                'rejected' => ['request_declined', 'Your reimbursement was rejected', "Request {$request->reimbursement_number} was rejected."],
                'returned' => ['request_declined', 'Your reimbursement needs correction', "Request {$request->reimbursement_number} was returned for correction."],
                'form_generated' => ['request_approved', 'Your reimbursement form is ready', "The form for {$request->reimbursement_number} is ready for download and signature."],
                'completed' => ['request_completed', 'Your reimbursement is completed', "Request {$request->reimbursement_number} has been fully completed."],
            ];

            if (isset($statusMap[$request->status])) {
                [$type, $title, $message] = $statusMap[$request->status];
                $notifyEmployee($request, $type, $title, $message, 'reimburse');
            }
        });

        // ================================================================
        // 5. JOB FULFILLMENT (Employee gets notified when assigned)
        // ================================================================
        JobFulfillment::created(function ($fulfillment) use ($notifyEmployee) {
            $jobRequest = JobRequest::find($fulfillment->job_request_id);
            if (! $jobRequest) {
                return;
            }

            $notifyEmployee(
                $jobRequest,
                'job_assigned',
                'A job has been assigned to you',
                'You have been assigned to fulfill job request #'.substr((string) $jobRequest->id, 0, 8)." ({$fulfillment->fulfillment_number}).",
                'jobs'
            );
        });

        // ================================================================
        // 6. HRIS MODULE NOTIFICATIONS
        // ================================================================

        // New Employee Added
        Employee::created(function ($employee) {
            $hrUsers = User::whereHas('roles', function ($r) {
                $r->whereIn('name', ['admin', 'hr_personnel']);
            })->get();

            foreach ($hrUsers as $user) {
                Notification::create([
                    'user_id' => $user->id,
                    'type' => 'employee_added',
                    'title' => 'New Employee Added',
                    'message' => "{$employee->f_name} {$employee->l_name} has been added to the system.",
                    'link' => "/hr/employees/{$employee->id}",
                    'is_read' => false,
                ]);
            }
        });

        // Employee Status Changed
        Employee::updated(function ($employee) {
            if ($employee->wasChanged('employment_status') && in_array($employee->employment_status, ['resigned', 'terminated'])) {
                $hrUsers = User::whereHas('roles', function ($r) {
                    $r->whereIn('name', ['admin', 'hr_personnel']);
                })->get();

                foreach ($hrUsers as $user) {
                    Notification::create([
                        'user_id' => $user->id,
                        'type' => 'employee_status_changed',
                        'title' => 'Employee Status Updated',
                        'message' => "{$employee->f_name} {$employee->l_name} is now marked as {$employee->employment_status}.",
                        'link' => "/hr/employees/{$employee->id}",
                        'is_read' => false,
                    ]);
                }
            }
        });

        // Payroll Period Generated
        PayrollPeriod::created(function ($period) {
            $hrUsers = User::whereHas('roles', function ($r) {
                $r->whereIn('name', ['admin', 'hr_personnel']);
            })->get();

            foreach ($hrUsers as $user) {
                Notification::create([
                    'user_id' => $user->id,
                    'type' => 'payroll_generated',
                    'title' => 'New Payroll Period Generated',
                    'message' => "A payroll period for {$period->start_date} to {$period->end_date} has been created.",
                    'link' => "/hr/payroll/{$period->id}",
                    'is_read' => false,
                ]);
            }
        });

        // Payslip Finalized or Paid
        Payslip::updated(function ($payslip) {
            if ($payslip->wasChanged('status') && in_array($payslip->status, ['finalized', 'paid'])) {
                $hrUsers = User::whereHas('roles', function ($r) {
                    $r->whereIn('name', ['admin', 'hr_personnel']);
                })->get();

                $title = $payslip->status === 'finalized' ? 'Payslip Finalized' : 'Payslip Paid';
                $message = $payslip->status === 'finalized'
                    ? "Payslip {$payslip->payslip_number} has been finalized and locked."
                    : "Payslip {$payslip->payslip_number} has been marked as paid.";

                foreach ($hrUsers as $user) {
                    Notification::create([
                        'user_id' => $user->id,
                        'type' => $payslip->status === 'paid' ? 'payslip_paid' : 'payslip_finalized',
                        'title' => $title,
                        'message' => $message,
                        'link' => "/hr/payslips/{$payslip->id}",
                        'is_read' => false,
                    ]);
                }
            }
        });

        // ================================================================
        // 7. ANNOUNCEMENTS (Notify everyone or specific roles)
        // ================================================================

        $sendAnnouncementNotifications = function ($announcement) {
            // Only send if the announcement is active
            if ($announcement->status !== 'active') {
                return;
            }

            $query = User::query();

            // If not global, filter by selected roles
            if (! $announcement->is_global) {
                $roleIds = $announcement->roles->pluck('id');
                $query->whereHas('roles', function ($q) use ($roleIds) {
                    $q->whereIn('roles.id', $roleIds);
                });
            }

            // Eager load roles to check them directly and prevent N+1 queries
            $users = $query->with('roles')->get();

            foreach ($users as $user) {
                // 🚨 FIX: Added Frontdesk check to route correctly
                $isHr = $user->roles->contains('name', 'hr_personnel') ||
                        $user->roles->contains('name', 'hr') ||
                        strtolower($user->active_role ?? '') === 'hr_personnel';

                $isFrontdesk = $user->roles->contains('name', 'frontdesk') ||
                               strtolower($user->active_role ?? '') === 'frontdesk';

                // Determine the correct link based on the user's role
                $link = $isHr ? '/hr/announcements' : ($isFrontdesk ? '/frontdesk/announcements' : '/announcements');

                Notification::create([
                    'user_id' => $user->id,
                    'type' => 'announcement',
                    'title' => 'New Announcement: '.$announcement->title,
                    'message' => $announcement->content,
                    'link' => $link,
                    'is_read' => false,
                ]);
            }
        };

        // Trigger when a new announcement is created
        Announcement::created(function ($announcement) use ($sendAnnouncementNotifications) {
            $announcement->load('roles');
            $sendAnnouncementNotifications($announcement);
        });

        // Trigger when an announcement is updated (e.g. Draft -> Active)
        Announcement::updated(function ($announcement) use ($sendAnnouncementNotifications) {
            if ($announcement->wasChanged('status') && $announcement->status === 'active') {
                $announcement->load('roles');
                $sendAnnouncementNotifications($announcement);
            }
        });

        // ================================================================
        // 8. FRONTDESK MODULE NOTIFICATIONS
        // ================================================================

        // Helper to notify Frontdesk and Admin
        $notifyFrontdeskAndAdmin = function ($type, $title, $message, $link) {
            $users = User::whereHas('roles', function ($q) {
                $q->whereIn('name', ['admin', 'frontdesk']);
            })->get();

            foreach ($users as $user) {
                Notification::create([
                    'user_id' => $user->id,
                    'type' => $type,
                    'title' => $title,
                    'message' => $message,
                    'link' => $link,
                    'is_read' => false,
                ]);
            }
        };

        // New Client Added
        Client::created(function ($client) use ($notifyFrontdeskAndAdmin) {
            $notifyFrontdeskAndAdmin(
                'client_added',
                'New Client Registered',
                "{$client->f_name} {$client->l_name} has been registered as a new client.",
                '/frontdesk/clients'
            );
        });

        // New Funeral Case Filed
        FuneralCase::created(function ($funeralCase) use ($notifyFrontdeskAndAdmin) {
            $notifyFrontdeskAndAdmin(
                'case_filed',
                'New Funeral Case Filed',
                "Funeral case {$funeralCase->case_number} has been filed.",
                '/frontdesk/cases'
            );
        });

        // Funeral Case Status Updated
        FuneralCase::updated(function ($funeralCase) use ($notifyFrontdeskAndAdmin) {
            if ($funeralCase->wasChanged('status')) {
                $notifyFrontdeskAndAdmin(
                    'case_status_updated',
                    'Funeral Case Status Updated',
                    "Case {$funeralCase->case_number} is now marked as {$funeralCase->status}.",
                    '/frontdesk/cases'
                );
            }
        });

        // New Body Retrieval Logged
        BodyRetrievalRecord::created(function ($record) use ($notifyFrontdeskAndAdmin) {
            $deceased = $record->deceasedProfile;
            $name = $deceased ? "{$deceased->f_name} {$deceased->l_name}" : 'a deceased profile';
            $notifyFrontdeskAndAdmin(
                'retrieval_logged',
                'New Body Retrieval Recorded',
                "A retrieval has been logged for {$name}.",
                '/frontdesk/body-retrievals'
            );
        });

        // ================================================================
        // 9. PURCHASING MODULE NOTIFICATIONS (Purchase Orders)
        // ================================================================

        // A purchase order is submitted for review -> alert every Admin.
        $notifyAdminsOfPendingPurchaseOrder = function (PurchaseOrder $purchaseOrder) {
            $admins = User::whereHas('roles', function ($query) {
                $query->where('name', RoleName::Admin->value);
            })->get();

            foreach ($admins as $admin) {
                Notification::create([
                    'user_id' => $admin->id,
                    'type' => 'purchase_order_pending',
                    'title' => 'Purchase Order Awaiting Review',
                    'message' => "Purchase order {$purchaseOrder->po_number} is pending admin review.",
                    'link' => "/admin/purchase-orders/{$purchaseOrder->id}/review",
                    'is_read' => false,
                ]);
            }
        };

        // An admin approves/declines -> alert the Property Custodian who prepared it.
        $notifyCustodianOfPurchaseOrderDecision = function (PurchaseOrder $purchaseOrder, string $status) {
            $preparerUserId = $purchaseOrder->prepared_by
                ? Employee::find($purchaseOrder->prepared_by)?->user_id
                : null;

            $recipients = $preparerUserId
                ? User::whereKey($preparerUserId)->get()
                : User::whereHas('roles', function ($query) {
                    $query->where('name', RoleName::PropertyCustodian->value);
                })->get();

            $isApproved = $status === 'approved';

            foreach ($recipients as $recipient) {
                Notification::create([
                    'user_id' => $recipient->id,
                    'type' => $isApproved ? 'purchase_order_approved' : 'purchase_order_declined',
                    'title' => $isApproved ? 'Purchase Order Approved' : 'Purchase Order Declined',
                    'message' => $isApproved
                        ? "Purchase order {$purchaseOrder->po_number} has been approved."
                        : "Purchase order {$purchaseOrder->po_number} has been declined.",
                    'link' => "/pc/purchase-orders/{$purchaseOrder->id}",
                    'is_read' => false,
                ]);
            }
        };

        PurchaseOrder::created(function (PurchaseOrder $purchaseOrder) use ($notifyAdminsOfPendingPurchaseOrder) {
            // Bulk-created POs rely on the DB default ("pending"), so the
            // freshly created model has no status attribute set yet.
            if (($purchaseOrder->status ?? 'pending') === 'pending') {
                $notifyAdminsOfPendingPurchaseOrder($purchaseOrder);
            }
        });

        PurchaseOrder::updated(function (PurchaseOrder $purchaseOrder) use ($notifyAdminsOfPendingPurchaseOrder, $notifyCustodianOfPurchaseOrderDecision) {
            if (! $purchaseOrder->wasChanged('status')) {
                return;
            }

            match ($purchaseOrder->status) {
                'pending' => $notifyAdminsOfPendingPurchaseOrder($purchaseOrder),
                'approved' => $notifyCustodianOfPurchaseOrderDecision($purchaseOrder, 'approved'),
                'declined' => $notifyCustodianOfPurchaseOrderDecision($purchaseOrder, 'declined'),
                default => null,
            };
        });
    }
}
