<?php

namespace App\Enums;

enum ActorRole: string
{
    case Customer = 'customer';
    case Driver = 'driver';
    case Laundry = 'laundry';
    case Admin = 'admin';
    case System = 'system';
}
