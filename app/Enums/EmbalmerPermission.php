<?php

namespace App\Enums;

enum EmbalmerPermission: string
{
    case CAN_REQUEST_ITEM = 'can.request.item';
    case CAN_REQUEST_JOB = 'can.request.job';
    case CAN_REQUEST_DISBURSEMENT = 'can.request.disbursement';
    case CAN_REQUEST_REIMBURSEMENT = 'can.request.reimbursement';
    case CAN_VIEW_HISTORY = 'can.view.history';
    case CAN_MANAGE_SETTINGS = 'can.manage.settings';
    case CAN_VIEW_ASSIGNED_DECEASED = 'can.view.assigned.deceased';
}
