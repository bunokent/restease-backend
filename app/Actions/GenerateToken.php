<?php

namespace App\Actions;

use App\Models\User;
use App\Models\UserToken;
use Illuminate\Support\Str;

class GenerateToken
{
    public function execute(User $user, string $type): string
    {
        do {
            $token = Str::random(64);
        } while (UserToken::where('token', $token)->exists());

        UserToken::create([
            'user_id' => $user->id,
            'token' => $token,
            'type' => strtolower(trim($type)),
            'expires_at' => now()->addMinutes(30),
        ]);

        return $token;
    }
}
