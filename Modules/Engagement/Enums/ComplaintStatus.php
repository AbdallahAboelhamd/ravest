<?php

namespace Modules\Engagement\Enums;

enum ComplaintStatus: string
{
    case Pending = 'pending';
    case Investigating = 'investigating';
    case Resolved = 'resolved';
    case Rejected = 'rejected';
}
