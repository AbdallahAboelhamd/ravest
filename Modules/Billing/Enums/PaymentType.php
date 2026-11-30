<?php

namespace Modules\Billing\Enums;

// Cash model v0.2 (docs/module-contracts.md §0.2): payments cover the platform
// fee only — charge and its refund. Order amounts are physical cash between
// customer, driver, and laundry; they never flow through the payments table.
enum PaymentType: string
{
    case Charge = 'charge';
    case Refund = 'refund';
}
