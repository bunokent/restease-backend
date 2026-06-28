<?php

namespace App\Actions;

use App\Mail\SetupEmail;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

class SendVerificationEmail
{
    public function execute(User $user, string $token, array $roles): void
    {
        $url = config('app.frontend_url') . '/auth/setup?token=' . $token;

        Mail::to($user->email)->send(new SetupEmail($url, $roles));
    }
}
