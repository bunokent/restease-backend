<?php

namespace App\Actions;

use App\Enums\TokenType;
use App\Mail\SetupEmail;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

class SendVerificationEmail
{
    public function execute(User $user, string $token, array $roles): void
    {
        $url = config('app.frontend_url') . '/auth/setup?token=' . $token . '&token_type=' . TokenType::Setup->value;

        Mail::to($user->email)->send(new SetupEmail($url, $roles));
    }
}
