<?php

namespace App\Enums;

enum FrontdeskPermission: string
{
    case CAN_MANAGE_CLIENTS = 'can.manage.clients';
    case CAN_MANAGE_CASES = 'can.manage.cases';
    case CAN_MANAGE_ANNOUNCEMENTS = 'can.manage.announcements';
    case CAN_MANAGE_ASSIGNMENT = 'can.manage.assignment';
}
