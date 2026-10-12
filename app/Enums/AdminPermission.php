<?php

namespace App\Enums;

enum AdminPermission: string
{
    case CAN_MANAGE_SUPPLIERS = 'can.manage.suppliers';
    case CAN_REVIEW_PURCHASE_ORDERS = 'can.review.purchase.orders';
    case CAN_MANAGE_INVENTORY = 'can.manage.inventory';
    case CAN_MANAGE_CASKETS = 'can.manage.caskets';
    case CAN_MANAGE_CLIENTS = 'can.manage.clients';
    case CAN_MANAGE_SERVICE_PACKAGES = 'can.manage.service.packages';
    case CAN_MANAGE_INCLUSIONS = 'can.manage.inclusions';
    case CAN_MANAGE_CASES = 'can.manage.cases';
    case CAN_MANAGE_ANNOUNCEMENTS = 'can.manage.announcements';
}
