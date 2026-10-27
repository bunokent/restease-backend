<?php

namespace App\Support;

use App\Enums\AdminPermission;
use App\Enums\CarpenterPermission;
use App\Enums\ClientPermission;
use App\Enums\DesignerPermission;
use App\Enums\DriverPermission;
use App\Enums\EmbalmerPermission;
use App\Enums\FrontdeskPermission;
use App\Enums\HRPersonnelPermission;
use App\Enums\PainterPermission;
use App\Enums\PropertyCustodianPermission;
use App\Enums\RiderPermission;
use App\Enums\RoleName;

class RolePermissionMap
{
    public static function map(): array
    {
        return [
            RoleName::Admin->value => array_map(
                fn ($p) => $p->value,
                AdminPermission::cases()
            ),
            RoleName::HRPersonnel->value => array_map(
                fn ($p) => $p->value,
                HRPersonnelPermission::cases()
            ),
            RoleName::Frontdesk->value => array_map(
                fn ($p) => $p->value,
                FrontdeskPermission::cases()
            ),
            RoleName::PropertyCustodian->value => array_map(
                fn ($p) => $p->value,
                PropertyCustodianPermission::cases()
            ),
            RoleName::Carpenter->value => array_map(
                fn ($p) => $p->value,
                CarpenterPermission::cases()
            ),
            RoleName::Painter->value => array_map(
                fn ($p) => $p->value,
                PainterPermission::cases()
            ),
            RoleName::Designer->value => array_map(
                fn ($p) => $p->value,
                DesignerPermission::cases()
            ),
            RoleName::Embalmer->value => array_map(
                fn ($p) => $p->value,
                EmbalmerPermission::cases()
            ),
            RoleName::Driver->value => array_map(
                fn ($p) => $p->value,
                DriverPermission::cases()
            ),
            RoleName::Rider->value => array_map(
                fn ($p) => $p->value,
                RiderPermission::cases()
            ),
            RoleName::Client->value => array_map(
                fn ($p) => $p->value,
                ClientPermission::cases()
            ),
        ];
    }
}
