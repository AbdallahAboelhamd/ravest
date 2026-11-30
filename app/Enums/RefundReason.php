<?php

namespace App\Enums;

enum RefundReason: string
{
    case OrderCancelled = 'order_cancelled';
    case Complaint = 'complaint';
    case PriceAdjustment = 'price_adjustment';
    case Returned = 'returned';
    case Other = 'other';
}
