<?php

namespace Modules\Logistics\Enums;

enum DriverAssignmentStatus: string
{
    case Assigned = 'assigned';
    case EnRoute = 'en_route';
    case Arrived = 'arrived';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Rejected = 'rejected';
    case Expired = 'expired';
}
