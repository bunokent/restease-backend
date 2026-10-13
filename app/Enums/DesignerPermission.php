<?php

namespace App\Enums;

enum DesignerPermission: string
{
    case CAN_VIEW_JOBS = 'can.view.jobs';
    case CAN_REQUEST_JOB = 'can.request.job';
    case CAN_VIEW_HISTORY = 'can.view.history';
    case CAN_MANAGE_SETTINGS = 'can.manage.settings';
}
