<?php

namespace App\Enums;

enum CarpenterPermission: string
{
    case CAN_VIEW_JOBS = 'can.view.jobs';
    case CAN_REQUEST_ITEM = 'can.request.item';
    case CAN_REQUEST_JOB = 'can.request.job';
    case CAN_REQUEST_DISBURSEMENT = 'can.request.disbursement';
    case CAN_REQUEST_REIMBURSEMENT = 'can.request.reimbursement';
    case CAN_REQUEST_CASH_ADVANCE = 'can.request.cash.advance';
    case CAN_VIEW_HISTORY = 'can.view.history';
    case CAN_MANAGE_SETTINGS = 'can.manage.settings';
}
