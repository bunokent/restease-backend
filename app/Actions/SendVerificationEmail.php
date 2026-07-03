<?php

namespace App\Actions;

use App\Enums\TokenType;
use App\Mail\SetupMail;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

class SendVerificationEmail
{
    public function execute(User $user, string $token, array $roles, string $f_name): void
    {
        $url = config('app.frontend_url') . '/auth/setup?token=' . $token . '&token_type=' . TokenType::Setup->value;

        Mail::to($user->email)->send(new SetupMail($f_name, $url, $roles));
    }
}
