<?php

namespace App\Enums;

enum PayrollPaymentType: string
{
    case Cash = 'cash';
    case Cheque = 'cheque';
}
