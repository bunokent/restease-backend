<?php

namespace App\Enums;

enum HRPersonnelPermission: string
{
    case CAN_MANAGE_EMPLOYEES = 'can.manage.employees';
    case CAN_MANAGE_ROLES = 'can.manage.roles';
    case CAN_MANAGE_PAYROLL = 'can.manage.payroll';
    case CAN_MANAGE_CASH_RETURNS = 'can.manage.cash.returns';
}
