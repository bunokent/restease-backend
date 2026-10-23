<?php

namespace App\Providers;

use App\Models\CashDisbursementRequest;
use App\Models\CashReimbursementRequest;
use App\Models\Employee;
use App\Models\JobFulfillment;
use App\Models\JobRequest;
use App\Models\Notification;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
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
    }
}
