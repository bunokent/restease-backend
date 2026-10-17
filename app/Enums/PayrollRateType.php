<?php

namespace App\Enums;

enum PayrollRateType: string
{
    case Day = 'day';
    case Night = 'night';
    case Flat = 'flat';
}
