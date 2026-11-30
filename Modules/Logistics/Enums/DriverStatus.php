<?php

namespace Modules\Logistics\Enums;

enum DriverStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Suspended = 'suspended';
    case Rejected = 'rejected';
}
