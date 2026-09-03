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
    case Driver = 'driver';
    case Rider = 'rider';
    case Client = 'client';
}
