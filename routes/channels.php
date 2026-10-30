<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function (User $user, string $id) {
    return (string) $user->id === (string) $id;
});

// Per-user notification feed. IDs are UUIDs, so compare as strings.
Broadcast::channel('notifications.{userId}', function (User $user, string $userId) {
    return (string) $user->id === (string) $userId;
});
