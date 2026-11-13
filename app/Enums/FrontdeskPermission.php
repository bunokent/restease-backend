<?php

namespace App\Enums;

enum FrontdeskPermission: string
{
    case CAN_MANAGE_CLIENTS = 'can.manage.clients';
    case CAN_MANAGE_CASES = 'can.manage.cases';
    case CAN_MANAGE_ANNOUNCEMENTS = 'can.manage.announcements';
    case CAN_MANAGE_ASSIGNMENT = 'can.manage.assignment';
    case CAN_REQUEST_ITEM = 'can.request.item';
    case CAN_REQUEST_JOB = 'can.request.job';
    case CAN_REQUEST_DISBURSEMENT = 'can.request.disbursement';
    case CAN_REQUEST_REIMBURSEMENT = 'can.request.reimbursement';
    case CAN_REQUEST_CASH_ADVANCE = 'can.request.cash.advance';
}
