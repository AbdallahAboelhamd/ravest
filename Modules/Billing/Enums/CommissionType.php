<?php

namespace Modules\Billing\Enums;

enum CommissionType: string
{
    case Percent = 'percent';
    case Fixed = 'fixed';
}
