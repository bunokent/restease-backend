<?php

namespace App\Enums;

enum AdminPermission: string
{
    case CAN_MANAGE_EMPLOYEES = 'can.manage.employees';
    case CAN_MANAGE_ROLES = 'can.manage.roles';
    case CAN_MANAGE_SUPPLIERS = 'can.manage.suppliers';
    case CAN_REVIEW_PURCHASE_ORDERS = 'can.review.purchase.orders';
    case CAN_MANAGE_INVENTORY = 'can.manage.inventory';
    case CAN_MANAGE_ITEM_INVENTORY = 'can.manage.item.inventory';
    case CAN_MANAGE_CASKET_INVENTORY = 'can.manage.casket.inventory';
    case CAN_MANAGE_MANUFACTURING = 'can.manage.manufacturing';
    case CAN_MANAGE_CLIENTS = 'can.manage.clients';
    case CAN_MANAGE_SERVICE_PACKAGES = 'can.manage.service.packages';
    case CAN_MANAGE_INCLUSIONS = 'can.manage.inclusions';
    case CAN_MANAGE_CASES = 'can.manage.cases';
    case CAN_MANAGE_PURCHASE_PAYMENTS = 'can.manage.purchase.payments';
    case CAN_VIEW_DELIVERIES = 'can.view.deliveries';
    case CAN_VIEW_RETURNS = 'can.view.returns';
    case CAN_MANAGE_CASH_RETURNS = 'can.manage.cash.returns';
    case CAN_MANAGE_ANNOUNCEMENTS = 'can.manage.announcements';
    case CAN_MANAGE_PAY_RATES = 'can.manage.pay.rates';
    case CAN_MANAGE_PAYROLL = 'can.manage.payroll';
    case CAN_MANAGE_ASSIGNMENT = 'can.manage.assignment';
}
