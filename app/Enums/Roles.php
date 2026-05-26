<?php

namespace App\Enums;

enum Roles: string
{
    case Admin = 'admin';
    case HumanResourcePersonnel = 'human_resource_personnel';
    case Frontdesk = 'frontdesk';
    case PropertyCustodian = 'property_custodian';
    case Carpenter = 'carpenter';
    case Painter = 'painter';
    case Designer = 'designer';
    case Driver = 'driver';
    case Rider = 'rider';

}
