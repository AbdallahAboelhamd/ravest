<?php

namespace Modules\Engagement\Enums;

enum PointTransactionReason: string
{
    case ReferralUse = 'referral_use';
    case OrderDiscount = 'order_discount';
    case Expiry = 'expiry';
    case AdminAdjustment = 'admin_adjustment';
}
