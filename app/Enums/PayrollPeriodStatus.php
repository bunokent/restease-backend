<?php

namespace App\Enums;

enum PayrollPeriodStatus: string
{
    case Open = 'open';
    case Closed = 'closed';
}
