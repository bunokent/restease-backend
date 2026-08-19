<?php

namespace App\Enums;

enum ItemInventoryLogType: string
{
    case Purchase = 'purchase';
    case Request = 'request';
    case Sale = 'sale';
    case Adjustment = 'adjustment';
}
