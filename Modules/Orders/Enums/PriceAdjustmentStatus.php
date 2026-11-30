<?php

namespace Modules\Orders\Enums;

enum PriceAdjustmentStatus: string
{
    case PendingCustomer = 'pending_customer';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case AutoApproved = 'auto_approved';
}
