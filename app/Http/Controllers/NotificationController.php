<?php
// app/Http/Controllers/NotificationController.php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class NotificationController extends Controller
{
    // Fetch notifications for the logged-in user (works for painter, carpenter & designer)
    public function index(Request $request)
    {
        $notifications = $request->user()
            ->notifications()
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'data' => $notifications->map(function ($notification) {
                return [
                    'id'        => (string) $notification->id,
                    'type'      => $notification->type,
                    'title'     => $notification->title,
                    'message'   => $notification->message,
                    'link'      => $notification->link,
                    'isRead'    => (bool) $notification->is_read,       
                    'createdAt' => $notification->created_at->toISOString(), 
                ];
            })->values(),
        ]);
    }

    // Mark a single notification as read
    public function markAsRead(Request $request, $id)
    {
        $notification = $request->user()
            ->notifications()
            ->findOrFail($id);

        $notification->update(['is_read' => true]);

        return response()->json(['message' => 'Marked as read']);
    }

    // Mark all notifications as read
    public function markAllAsRead(Request $request)
    {
        $request->user()
            ->notifications()
            ->where('is_read', false)
            ->update(['is_read' => true]);

        return response()->json(['message' => 'All marked as read']);
    }
}