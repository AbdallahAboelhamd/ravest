<?php

namespace App\Enums;

enum ComplaintStatus: string
{
    case Pending = 'pending';
    case Investigating = 'investigating';
    case Resolved = 'resolved';
    case Rejected = 'rejected';
}
