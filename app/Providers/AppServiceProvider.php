<?php

namespace App\Providers;

use App\Models\CashDisbursementRequest;
use App\Models\CashReimbursementRequest;
use App\Models\Employee;
use App\Models\JobRequest;
use App\Models\Notification;
use App\Models\Request;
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
        // ================================================================
        // 0. MORPH MAP — the cash request history trail is shared by the
        //    disbursement and the reimbursement tables, so both models are
        //    registered under a short alias.
        // ================================================================
        Relation::morphMap([
            'cash_disbursement_request' => CashDisbursementRequest::class,
            'cash_reimbursement_request' => CashReimbursementRequest::class,
        ]);

        // ================================================================
        // 1. LISTEN FOR ITEM REQUESTS (REQUISITIONS)
        // ================================================================
        Request::updated(function ($request) {
            if ($request->wasChanged('status')) {
                $employee = Employee::find($request->employee_id);
                $userId = $employee?->user_id;

                if (! $userId) {
                    return;
                }

                // 👇 FIX: Use the emp_role saved on the request itself!
                $role = strtolower($request->emp_role ?? 'carpenter');
                $link = "/{$role}/request?tab=items";

                if ($request->status === 'approved') {
                    Notification::create([
                        'user_id' => $userId,
                        'type' => 'request_approved',
                        'title' => 'Your item request was approved',
                        'message' => "Item request {$request->request_number} has been approved.",
                        'link' => $link,
                        'is_read' => false,
                    ]);
                } elseif ($request->status === 'declined' || $request->status === 'disapproved') {
                    Notification::create([
                        'user_id' => $userId,
                        'type' => 'request_declined',
                        'title' => 'Your item request was declined',
                        'message' => "Item request {$request->request_number} was declined.",
                        'link' => $link,
                        'is_read' => false,
                    ]);
                } elseif ($request->status === 'completed') {
                    Notification::create([
                        'user_id' => $userId,
                        'type' => 'request_completed',
                        'title' => 'Your item request is ready',
                        'message' => "Item request {$request->request_number} is completed and ready for pickup.",
                        'link' => $link,
                        'is_read' => false,
                    ]);
                }
            }
        });

        // ================================================================
        // 2. LISTEN FOR JOB REQUESTS
        // ================================================================
        JobRequest::updated(function ($request) {
            if ($request->wasChanged('status')) {
                $employee = Employee::find($request->employee_id);
                $userId = $employee?->user_id;

                if (! $userId) {
                    return;
                }

                $role = strtolower($request->emp_role ?? 'carpenter');
                $link = "/{$role}/request?tab=jobs";
                $shortId = substr((string) $request->id, 0, 8);

                if ($request->status === 'approved') {
                    Notification::create([
                        'user_id' => $userId,
                        'type' => 'request_approved',
                        'title' => 'Your job request was approved',
                        'message' => "Job request #{$shortId} has been approved.",
                        'link' => $link,
                        'is_read' => false,
                    ]);
                } elseif ($request->status === 'disapproved') {
                    Notification::create([
                        'user_id' => $userId,
                        'type' => 'request_declined',
                        'title' => 'Your job request was disapproved',
                        'message' => "Job request #{$shortId} was disapproved.",
                        'link' => $link,
                        'is_read' => false,
                    ]);
                }
            }
        });
    }
}
