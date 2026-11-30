<?php

namespace App\Enums;

enum UserRole: string
{
    case Customer = 'customer';
    case Driver = 'driver';
    case LaundryOwner = 'laundry_owner';
    case LaundryStaff = 'laundry_staff';
    case Admin = 'admin';
    case AdminStaff = 'admin_staff';
}
