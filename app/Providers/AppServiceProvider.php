<?php

namespace App\Providers;

use App\Models\Announcement;
use App\Models\CashDisbursementRequest;
use App\Models\CashReimbursementRequest;
use App\Models\Client;
use App\Models\Employee;
use App\Models\FuneralCase;
use App\Models\IntermentAssignment;
use App\Models\JobFulfillment;
use App\Models\JobRequest;
use App\Models\Notification;
use App\Models\PurchaseOrder;
use App\Models\Request;
use App\Models\RequestItem;
use App\Models\RequestItemUpdate;
use App\Models\Transport;
use App\Models\User;
use App\Support\Notifications\CashDisbursementNotification;
use App\Support\Notifications\PurchaseOrderNotification;
use App\Support\Notifications\PurchaseRequestNotification;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Throwable;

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
        // 1. ITEM REQUESTS (For Employees & Property Custodians)
        // ================================================================
        $purchaseRequestNotifications = app(PurchaseRequestNotification::class);

        // New request filed -> notify the property custodians.
        Request::created(
            fn (Request $request) => $purchaseRequestNotifications->notifyCreated($request)
        );

        // Request status changed -> notify the requestor.
        Request::updated(
            fn (Request $request) => $purchaseRequestNotifications->notifyUpdated($request)
        );

        // A single request item processed -> notify the requestor about that item.
        RequestItem::updated(
            fn (RequestItem $requestItem) => $purchaseRequestNotifications->notifyItemUpdated($requestItem)
        );

        // A request item was edited by the PC/Admin -> point the requestor to the updates.
        RequestItemUpdate::created(
            fn (RequestItemUpdate $update) => $purchaseRequestNotifications->notifyItemChanged($update)
        );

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
        // 3. CASH DISBURSEMENT REQUESTS (Admins + HR on filing, requester on
        //    each workflow step)
        // ================================================================
        $cashDisbursementNotifications = app(CashDisbursementNotification::class);

        CashDisbursementRequest::created(
            fn (CashDisbursementRequest $request) => $cashDisbursementNotifications->notifyCreated($request)
        );

        CashDisbursementRequest::updated(
            fn (CashDisbursementRequest $request) => $cashDisbursementNotifications->notifyUpdated($request)
        );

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

        // ================================================================
        // 7. ANNOUNCEMENTS (Notify everyone or specific roles)
        // ================================================================

        // Where each role reads announcements. A role-targeted announcement must
        // link its recipients to a page their role can actually open — not the
        // public /announcements page, which is meant for global announcements.
        $announcementLinks = [
            'admin' => '/admin/announcements',
            'hr_personnel' => '/hr/announcements',
            'frontdesk' => '/frontdesk/announcements',
            'property_custodian' => '/pc/announcements',
            'carpenter' => '/carpenter/announcement',
            'painter' => '/painter/announcement',
            'designer' => '/designer/announcement',
            'driver' => '/driver/announcement',
            'rider' => '/rider/announcement',
        ];

        $sendAnnouncementNotifications = function ($announcement) use ($announcementLinks) {
            // Only active announcements are announced.
            if ($announcement->status !== 'active') {
                return;
            }

            $targetRoles = $announcement->roles
                ->pluck('name')
                ->map(fn ($name) => strtolower($name))
                ->all();

            // A role-targeted announcement with no roles reaches nobody.
            if (! $announcement->is_global && empty($targetRoles)) {
                return;
            }

            $query = User::with('roles');

            // Global → everyone; otherwise only users who have a targeted role.
            if (! $announcement->is_global) {
                $query->whereHas('roles', function ($roles) use ($targetRoles) {
                    $roles->whereIn('roles.name', $targetRoles);
                });
            }

            foreach ($query->get() as $user) {
                $userRoles = $user->roles
                    ->pluck('name')
                    ->map(fn ($name) => strtolower($name))
                    ->all();

                // The user's roles that can actually see this announcement.
                $visibleRoles = $announcement->is_global
                    ? $userRoles
                    : array_values(array_intersect($userRoles, $targetRoles));

                if (empty($visibleRoles)) {
                    continue;
                }

                // Prefer the role the user is signed in as: RoleGuard only lets
                // them open the page for their active_role. If the active role
                // cannot see this announcement (multi-role user signed in as a
                // different role) link the public page instead of a page their
                // active role would be blocked from.
                $activeRole = strtolower($user->active_role ?? '');
                $link = null;

                if ($activeRole !== '' && in_array($activeRole, $visibleRoles, true)) {
                    $link = $announcementLinks[$activeRole] ?? null;
                }

                // No active role chosen yet: any visible role with a page works.
                if ($link === null && $activeRole === '') {
                    foreach ($visibleRoles as $roleName) {
                        if (isset($announcementLinks[$roleName])) {
                            $link = $announcementLinks[$roleName];
                            break;
                        }
                    }
                }

                // Roles without a dedicated page (e.g. embalmer, client) fall
                // back to the public page, which still shows signed-in users'
                // role-targeted announcements.
                $link ??= '/announcements';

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

        // New announcement. Role assignments are attached by the caller *after*
        // Announcement::create() returns, so defer until the surrounding
        // transaction commits and then reload to pick the roles up.
        Announcement::created(function (Announcement $announcement) use ($sendAnnouncementNotifications) {
            $announcementId = $announcement->getKey();

            DB::afterCommit(function () use ($announcementId, $sendAnnouncementNotifications) {
                try {
                    $fresh = Announcement::with('roles')->find($announcementId);

                    if ($fresh) {
                        $sendAnnouncementNotifications($fresh);
                    }
                } catch (Throwable $error) {
                    report($error);
                }
            });
        });

        // Draft → Active. By the time this fires the roles already exist.
        Announcement::updated(function (Announcement $announcement) use ($sendAnnouncementNotifications) {
            if (! $announcement->wasChanged('status') || $announcement->status !== 'active') {
                return;
            }

            $announcementId = $announcement->getKey();

            DB::afterCommit(function () use ($announcementId, $sendAnnouncementNotifications) {
                try {
                    $fresh = Announcement::with('roles')->find($announcementId);

                    if ($fresh) {
                        $sendAnnouncementNotifications($fresh);
                    }
                } catch (Throwable $error) {
                    report($error);
                }
            });
        });

        // ================================================================
        // 8. FRONTDESK MODULE NOTIFICATIONS
        // ================================================================

        // Helper to notify Frontdesk and Admin. Case and client pages exist
        // under both role prefixes, so each recipient gets a link their active
        // role can actually open (/admin/... or /frontdesk/...).
        $notifyFrontdeskAndAdmin = function ($type, $title, $message, $resourcePath) {
            $users = User::whereHas('roles', function ($q) {
                $q->whereIn('name', ['admin', 'frontdesk']);
            })->with('roles')->get();

            foreach ($users as $user) {
                $role = strtolower((string) $user->active_role);

                if (! in_array($role, ['admin', 'frontdesk'], true)) {
                    $role = $user->roles->contains('name', 'admin') ? 'admin' : 'frontdesk';
                }

                Notification::create([
                    'user_id' => $user->id,
                    'type' => $type,
                    'title' => $title,
                    'message' => $message,
                    'link' => "/{$role}{$resourcePath}",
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
                '/clients/'.$client->id
            );
        });

        // New Funeral Case Filed
        FuneralCase::created(function ($funeralCase) use ($notifyFrontdeskAndAdmin) {
            $notifyFrontdeskAndAdmin(
                'case_filed',
                'New Funeral Case Filed',
                "Funeral case {$funeralCase->case_number} has been filed.",
                '/cases/'.$funeralCase->id
            );
        });

        // Funeral Case Status Updated
        FuneralCase::updated(function ($funeralCase) use ($notifyFrontdeskAndAdmin) {
            if ($funeralCase->wasChanged('status')) {
                $notifyFrontdeskAndAdmin(
                    'case_status_updated',
                    'Funeral Case Status Updated',
                    "Case {$funeralCase->case_number} is now marked as {$funeralCase->status}.",
                    '/cases/'.$funeralCase->id
                );
            }
        });

        // ================================================================
        // 9. PURCHASING MODULE NOTIFICATIONS (Purchase Orders)
        // ================================================================

        $purchaseOrderNotifications = app(PurchaseOrderNotification::class);

        PurchaseOrder::created(
            fn (PurchaseOrder $purchaseOrder) => $purchaseOrderNotifications->notifyCreated($purchaseOrder)
        );

        PurchaseOrder::updated(
            fn (PurchaseOrder $purchaseOrder) => $purchaseOrderNotifications->notifyUpdated($purchaseOrder)

        );

        // ================================================================
        // 10. TRANSPORT MODULE (Notify Riders when dispatched)
        // ================================================================

        Transport::created(function ($transport) {
            if (! $transport->rider_id) {
                return;
            }

            $rider = Employee::find($transport->rider_id);
            $userId = $rider?->user_id;
            if (! $userId) {
                return;
            }

            Notification::create([
                'user_id' => $userId,
                'type' => 'trip_assigned',
                'title' => 'New Trip Assigned',
                'message' => "You have been dispatched for trip {$transport->transport_number} to {$transport->recipient_name}.",
                'link' => '/rider/trip',
                'is_read' => false,
            ]);
        });

        // ================================================================
        // 11. INTERMENT ASSIGNMENTS (Notify Drivers when assigned)
        // ================================================================

        IntermentAssignment::created(function ($assignment) {
            if (! $assignment->driver_id) {
                return;
            }

            $driver = Employee::find($assignment->driver_id);
            $userId = $driver?->user_id;
            if (! $userId) {
                return;
            }

            Notification::create([
                'user_id' => $userId,
                'type' => 'trip_assigned',
                'title' => 'New Interment Assignment',
                'message' => 'You have been assigned to deliver an interment to '.($assignment->destination ?? 'the cemetery').'.',
                'link' => '/driver/interment-assignments',
                'is_read' => false,
            ]);
        });
    }
}
