<?php

namespace App\Enums;

enum ItemInventoryLogType: string
{
    case Purchase = 'purchase';
    case Return = 'return';
    case Delivery = 'delivery';
    case Request = 'request';
    case Sale = 'sale';
    case Adjustment = 'adjustment';
    case Dispatch = 'dispatch';
    case DispatchReturn = 'dispatch_return';
}
