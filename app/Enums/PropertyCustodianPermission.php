<?php

namespace App\Enums;

enum PropertyCustodianPermission: string
{
    case CAN_MANAGE_SUPPLIERS = 'can.manage.suppliers';
    case CAN_REVIEW_REQUEST = 'can.review.request';
    case CAN_MANAGE_TRANSPORTS = 'can.manage.transports';
    case CAN_REVIEW_PURCHASE_ORDERS = 'can.review.purchase.orders';
    case CAN_MANAGE_ITEM_INVENTORY = 'can.manage.item.inventory';
    case CAN_MANAGE_CASKET_INVENTORY = 'can.manage.casket.inventory';
    case CAN_MANAGE_DELIVERIES = 'can.manage.deliveries';
    case CAN_MANAGE_RETURNS = 'can.manage.returns';
    case CAN_MANAGE_PURCHASE_PAYMENTS = 'can.manage.purchase.payments';
    case CAN_MANAGE_CASH_RETURNS = 'can.manage.cash.returns';
    case CAN_REQUEST_JOB = 'can.request.job';
    case CAN_REQUEST_DISBURSEMENT = 'can.request.disbursement';
    case CAN_REQUEST_REIMBURSEMENT = 'can.request.reimbursement';
    case CAN_REQUEST_CASH_ADVANCE = 'can.request.cash.advance';
    case CAN_VIEW_WAKE_SCHEDULE = 'can.view.wake.schedule';
    case CAN_VIEW_ANNOUNCEMENTS = 'can.view.announcements';
}
