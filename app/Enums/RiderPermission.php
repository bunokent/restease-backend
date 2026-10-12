<?php

namespace App\Enums;

enum RiderPermission: string
{
    case CAN_VIEW_HISTORY = 'can.view.history';
    case CAN_MANAGE_SETTINGS = 'can.manage.settings';
}
