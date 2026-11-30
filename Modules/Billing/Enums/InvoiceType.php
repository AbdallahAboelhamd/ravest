<?php

namespace Modules\Billing\Enums;

enum InvoiceType: string
{
    case Customer = 'customer';
    case LaundryCommission = 'laundry_commission';
}
