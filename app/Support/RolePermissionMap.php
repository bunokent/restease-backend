<?php

namespace App\Support;

use App\Enums\Permissions;
use App\Enums\Roles;

class RolePermissionMap
{
    public static function map(): array {
        $map = [];

        foreach (Roles::cases() as $role) {
            $map[$role->value] = [
                Permissions::CAN_REQUEST_ITEM,
                Permissions::CAN_REQUEST_JOB
            ];
        }

        $map[Roles::PropertyCustodian->value] = array_merge(
            $map[Roles::PropertyCustodian->value] ?? [],
            [
                Permissions::CAN_MANAGE_INVENTORY,
                Permissions::CAN_MANAGE_PO
            ]
        );

        return $map;
    }
}
