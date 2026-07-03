<?php

namespace App\Enums;

enum TokenType: string
{
    case ForgotPassword = 'forgot_password';
    case Setup = 'setup';
}
