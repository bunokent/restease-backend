<?php

namespace App\Enums;

enum CasketInventoryLogType: string
{
    case Delivery = 'delivery';
    case Return = 'return';
    case Adjustment = 'adjustment';
    case Manufacture = 'manufacture';
    case Usage = 'usage';
}
