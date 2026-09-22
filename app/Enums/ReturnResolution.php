<?php

namespace App\Enums;

enum ReturnResolution: string
{
    case Pending = 'pending';
    case Refunded = 'refunded';
    case Replaced = 'replaced';
}
