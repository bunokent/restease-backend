<?php

namespace App\Enums;

enum HRPersonnelPermission: string
{
    case CAN_MANAGE_EMPLOYEES = 'can.manage.employees';
    case CAN_MANAGE_ROLES = 'can.manage.roles';
    case CAN_MANAGE_PAYROLL = 'can.manage.payroll';
    case CAN_MANAGE_CASH_RETURNS = 'can.manage.cash.returns';
    case CAN_REQUEST_ITEM = 'can.request.item';
    case CAN_REQUEST_JOB = 'can.request.job';
    case CAN_REQUEST_DISBURSEMENT = 'can.request.disbursement';
    case CAN_REQUEST_REIMBURSEMENT = 'can.request.reimbursement';
    case CAN_REQUEST_CASH_ADVANCE = 'can.request.cash.advance';
}
