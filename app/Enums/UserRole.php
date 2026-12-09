<?php

namespace App\Enums;

enum UserRole: string
{
    case Customer = 'customer';
    case Driver = 'driver';
    case Laundry = 'laundry';
    case Admin = 'admin';
    case AdminStaff = 'admin_staff';
    case AdminViewer = 'admin_viewer';
}
