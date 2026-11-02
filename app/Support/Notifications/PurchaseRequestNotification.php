<?php

namespace App\Support\Notifications;

use App\Enums\RoleName;
use App\Models\Notification;
use App\Models\Request;
use App\Models\RequestItem;
use App\Models\RequestItemUpdate;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Purchase request (item request) notification rules.
 *
 * - A request is filed -> every Property Custodian is alerted to review it.
 * - The request status changes -> the requestor is told it was approved/declined.
 * - A single request item is processed -> the requestor is told about that item
 *   (requests are often processed piecemeal, so one item can be approved while
 *   the rest are still pending).
 * - A Property Custodian / Admin edits a request item -> the requestor is told
 *   to check the request item updates trail.
 *
 * Wired up from AppServiceProvider via the Request / RequestItem /
 * RequestItemUpdate model events.
 */
class PurchaseRequestNotification
{
    /**
     * A new request was filed -> alert the property custodians.
     */
    public function notifyCreated(Request $request): void
    {
        $custodians = User::whereHas('roles', function ($query) {
            $query->where('name', RoleName::PropertyCustodian->value);
        })->get();

        foreach ($custodians as $custodian) {
            Notification::create([
                'user_id' => $custodian->id,
                'type' => 'request_submitted',
                'title' => 'New Purchase Request',
                'message' => "Request {$request->request_number} has been submitted and is awaiting review.",
                'link' => "/pc/purchase-requests/{$request->id}",
                'is_read' => false,
            ]);
        }
    }

    /**
     * The overall request status changed -> tell the requestor.
     */
    public function notifyUpdated(Request $request): void
    {
        if (! $request->wasChanged('status')) {
            return;
        }

        $statusMap = [
            'approved' => ['request_approved', 'Your request was approved', "Item request {$request->request_number} has been approved."],
            'declined' => ['request_declined', 'Your request was declined', "Item request {$request->request_number} was declined."],
            'completed' => ['request_completed', 'Your request is ready', "Item request {$request->request_number} is completed and ready for pickup."],
        ];

        if (! isset($statusMap[$request->status])) {
            return;
        }

        [$type, $title, $message] = $statusMap[$request->status];

        $this->notifyRequestor($request, $type, $title, $message);
    }

    /**
     * A single request item was processed -> tell the requestor about that item.
     * Requests are processed item by item, so an item can be approved while the
     * rest of the request is still pending.
     */
    public function notifyItemUpdated(RequestItem $requestItem): void
    {
        if (! $requestItem->wasChanged('status')) {
            return;
        }

        if (! in_array($requestItem->status, ['approved', 'declined'], true)) {
            return;
        }

        $request = $requestItem->request;

        if (! $request) {
            return;
        }

        $label = $this->itemLabel($requestItem);
        $isApproved = $requestItem->status === 'approved';

        if ($isApproved) {
            $type = 'request_item_approved';
            $title = 'Request Item Approved';
            $message = "{$label} has been approved by the Property Custodian in your request {$request->request_number}.";
        } else {
            $type = 'request_item_declined';
            $title = 'Request Item Declined';
            $message = "{$label} has been declined in your request {$request->request_number}.";
        }

        $this->notifyRequestor($request, $type, $title, $message);
    }

    /**
     * A purchase-order line was closed short of the requested quantity -> tell
     * the requestor exactly how much was supplied and invite them to file a new
     * request for the shortfall (the old line is terminal, so it never returns
     * to the pool on its own).
     */
    public function notifyShortFulfilled(RequestItem $requestItem, float $received): void
    {
        $request = $requestItem->request;

        if (! $request) {
            return;
        }

        $requested = (float) $requestItem->quantity;
        $short = max($requested - $received, 0);
        $label = $this->itemLabel($requestItem);
        $shortText = rtrim(rtrim(number_format($short, 2), '0'), '.');
        $receivedText = rtrim(rtrim(number_format($received, 2), '0'), '.');
        $requestedText = rtrim(rtrim(number_format($requested, 2), '0'), '.');

        if ($short > 0) {
            $type = 'request_item_short';
            $title = 'Request Item Supplied Short';
            $message = "{$label} in request {$request->request_number} was supplied short: "
                ."{$receivedText} of {$requestedText} received ({$shortText} short). "
                .'You can file a new request for the remaining quantity.';
        } else {
            $type = 'request_item_fulfilled';
            $title = 'Request Item Fulfilled';
            $message = "{$label} in request {$request->request_number} has been fully supplied "
                ."({$receivedText} of {$requestedText}).";
        }

        $this->notifyRequestor($request, $type, $title, $message);
    }

    /**
     * A Property Custodian / Admin changed a request item -> tell the requestor
     * to review the request item updates trail. The requestor's own edits are
     * ignored.
     */
    public function notifyItemChanged(RequestItemUpdate $update): void
    {
        if (! Auth::check()) {
            return;
        }

        $requestItem = $update->requestItem;
        $request = $requestItem?->request;

        if (! $request) {
            return;
        }

        $request->loadMissing('employee');

        // The requestor edited their own item - no need to notify them.
        if ((string) $request->employee?->user_id === (string) Auth::id()) {
            return;
        }

        $label = $this->itemLabel($requestItem);

        $this->notifyRequestor(
            $request,
            'request_item_changed',
            'Your Request Was Updated',
            "{$label} in your request {$request->request_number} was changed by the Property Custodian. Check the request item updates for details."
        );
    }

    /**
     * "{item name} ({item description})" - falls back gracefully when the
     * request item is not linked to a stocked item (e.g. casket requests).
     */
    private function itemLabel(RequestItem $requestItem): string
    {
        $requestItem->loadMissing('itemDetail.item');

        $name = $requestItem->itemDetail?->item?->name;
        $description = $requestItem->itemDetail?->description;

        if ($name && $description) {
            return "{$name} ({$description})";
        }

        return $name ?? $description ?? 'An item';
    }

    /**
     * Create a notification for the employee who filed the request, linking
     * back to their role's request page.
     */
    private function notifyRequestor(Request $request, string $type, string $title, string $message): void
    {
        $request->loadMissing('employee');

        $userId = $request->employee?->user_id;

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
            'link' => "/{$role}/request?tab=items",
            'is_read' => false,
        ]);
    }
}
