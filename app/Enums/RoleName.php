<?php

namespace App\Enums;

enum RoleName: string
{
    case Admin = 'admin';
    case HRPersonnel = 'hr_personnel';
    case Frontdesk = 'frontdesk';
    case PropertyCustodian = 'property_custodian';
    case Carpenter = 'carpenter';
    case Painter = 'painter';
    case Designer = 'designer';
    case Embalmer = 'embalmer';
    case Driver = 'driver';
    case Rider = 'rider';
    case Client = 'client';

    public function displayName(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::HRPersonnel => 'HR Personnel',
            self::Frontdesk => 'Frontdesk',
            self::PropertyCustodian => 'Property Custodian',
            self::Carpenter => 'Carpenter',
            self::Painter => 'Painter',
            self::Designer => 'Designer',
            self::Embalmer => 'Embalmer',
            self::Driver => 'Driver',
            self::Rider => 'Rider',
            self::Client => 'Client',
            default => null,
        };
    }

    /**
     * Roles that are paid through task-based payroll and can have pay rates.
     *
     * @return array<int, string>
     */
    public static function payrollRoles(): array
    {
        return [
            self::Driver->value,
            self::Carpenter->value,
            self::Painter->value,
            self::Designer->value,
        ];
    }
}
