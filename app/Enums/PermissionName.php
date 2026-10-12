<?php

namespace App\Enums;

enum PermissionName: string
{
    // ITEM REQUESTS PERMISSIONS
    case CAN_REQUEST_ITEM = 'can.request.item';

    // JOB REQUESTS PERMISSIONS
    case CAN_REQUEST_JOB = 'can.request.job';
    // INVENTORY PERMISSION
    case CAN_MANAGE_INVENTORY = 'can.manage.inventory';
    // PURCHASE ORDER PERMISSION
    case CAN_MANAGE_PO = 'can.manage.po';
}
