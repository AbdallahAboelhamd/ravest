<?php

namespace App\Enums;

enum ActorRole: string
{
    case Customer = 'customer';
    case Driver = 'driver';
    case LaundryStaff = 'laundry_staff';
    case Admin = 'admin';
    case AdminStaff = 'admin_staff';
    case System = 'system';
}
