<?php

namespace App\Enums;

enum CommissionType: string
{
    case Percent = 'percent';
    case Fixed = 'fixed';
}
