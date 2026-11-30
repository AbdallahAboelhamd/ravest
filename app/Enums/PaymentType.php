<?php

namespace App\Enums;

enum PaymentType: string
{
    case Charge = 'charge';
    case Adjustment = 'adjustment';
    case Refund = 'refund';
    case PartialRefund = 'partial_refund';
}
