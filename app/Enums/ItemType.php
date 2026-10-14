<?php

namespace App\Enums;

enum ItemType: string
{
    case Fixed = 'fixed';
    case Consumable = 'consumable';
    case Casket = 'casket';
}
