<?php

namespace App\Enums;

enum WalletTransactionReason: string
{
    case Settlement = 'settlement';
    case Payout = 'payout';
    case RefundClawback = 'refund_clawback';
    case Adjustment = 'adjustment';
}
