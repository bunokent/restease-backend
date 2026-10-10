<?php

namespace App\Enums;

enum ReturnResolution: string
{
    case Refund = 'refund';
    case Replace = 'replace';
}
