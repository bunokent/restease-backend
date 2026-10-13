<?php

namespace App\Enums;

enum DriverPermission: string
{
    case CAN_VIEW_TRIPS = 'can.view.trips';
    case CAN_MANAGE_SETTINGS = 'can.manage.settings';
}
