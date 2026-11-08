<?php

namespace App\Support\Notifications;

use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\Notification;
use App\Models\PurchaseOrder;
use App\Models\User;

/**
 * Purchase order notification rules.
 *
 * Pending orders are surfaced to admins for review; approval/decline decisions
 * are sent back to the property custodian responsible for the order. Wired up
 * from AppServiceProvider via the PurchaseOrder model events.
 */
class PurchaseOrderNotification
{
    /**
     * A purchase order was created.
     */
    public function notifyCreated(PurchaseOrder $purchaseOrder): void
    {
        // Bulk-created POs rely on the DB default ("pending"), so a freshly
        // created model may not have the status attribute hydrated yet.
        if (($purchaseOrder->status ?? 'pending') === 'pending') {
            $this->notifyAdminsOfPendingReview($purchaseOrder);
        }
    }

    /**
     * A purchase order was updated - only react to status transitions.
     */
    public function notifyUpdated(PurchaseOrder $purchaseOrder): void
    {
        if (! $purchaseOrder->wasChanged('status')) {
            return;
        }

        match ($purchaseOrder->status) {
            'pending' => $this->notifyAdminsOfPendingReview($purchaseOrder),
            'approved' => $this->notifyCustodianOfDecision($purchaseOrder, 'approved'),
            'declined' => $this->notifyCustodianOfDecision($purchaseOrder, 'declined'),
            'cancelled' => $this->notifyAdminsOfCancellation($purchaseOrder),
            default => null,
        };
    }

    /**
     * A purchase order is submitted for review -> alert every Admin.
     */
    public function notifyAdminsOfPendingReview(PurchaseOrder $purchaseOrder): void
    {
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
    }

    /**
     * A Property Custodian cancelled an undelivered order -> alert every Admin.
     */
    public function notifyAdminsOfCancellation(PurchaseOrder $purchaseOrder): void
    {
        $admins = User::whereHas('roles', function ($query) {
            $query->where('name', RoleName::Admin->value);
        })->get();

        foreach ($admins as $admin) {
            Notification::create([
                'user_id' => $admin->id,
                'type' => 'purchase_order_cancelled',
                'title' => 'Purchase Order Cancelled',
                'message' => "Purchase order {$purchaseOrder->po_number} has been cancelled.",
                'link' => "/admin/purchase-orders/{$purchaseOrder->id}",
                'is_read' => false,
            ]);
        }
    }

    /**
     * An admin approves/declines -> alert the Property Custodian who prepared it.
     */
    public function notifyCustodianOfDecision(PurchaseOrder $purchaseOrder, string $status): void
    {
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
    }
}
