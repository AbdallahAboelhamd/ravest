<?php

namespace Modules\Billing\Enums;

enum CommissionScope: string
{
    case Global = 'global';
    case Laundry = 'laundry';
    case Category = 'category';
}
