<?php

namespace App\Support;

use App\Enums\PermissionName;
use App\Enums\RoleName;

class RolePermissionMap
{
    public static function map(): array {
        $map = [];

        foreach (RoleName::cases() as $role) {
            $map[$role->value] = [
                PermissionName::CAN_REQUEST_ITEM,
                PermissionName::CAN_REQUEST_JOB
            ];
        }

        $map[RoleName::PropertyCustodian->value] = array_merge(
            $map[RoleName::PropertyCustodian->value] ?? [],
            [
                PermissionName::CAN_MANAGE_INVENTORY,
                PermissionName::CAN_MANAGE_PO
            ]
        );

        return $map;
    }
}
