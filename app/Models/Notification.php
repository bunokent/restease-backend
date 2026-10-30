<?php

// app/Models/Notification.php

namespace App\Models;

use App\Events\NotificationCreated;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Throwable;

class Notification extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'user_id',
        'type',
        'title',
        'message',
        'link',
        'is_read',
    ];

    protected $casts = [
        'is_read' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Push every new notification to its owner over the websocket. Broadcasting
     * failures are swallowed so a Reverb outage can never break the write path
     * (the frontend still picks the notification up via its polling fallback).
     */
    protected static function booted(): void
    {
        static::created(function (Notification $notification): void {
            try {
                broadcast(new NotificationCreated($notification));
            } catch (Throwable $throwable) {
                Log::warning('Failed to broadcast notification', [
                    'notification_id' => $notification->id,
                    'message' => $throwable->getMessage(),
                ]);
            }
        });
    }
}
