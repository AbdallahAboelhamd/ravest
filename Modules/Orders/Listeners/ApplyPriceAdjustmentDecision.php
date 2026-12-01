<?php

namespace Modules\Orders\Listeners;

use Modules\LaundryOps\Events\PriceAdjustmentDecided;
use Modules\LaundryOps\Models\OrderPriceAdjustment;
use Modules\Orders\Models\Order;

class ApplyPriceAdjustmentDecision
{
    public function handle(PriceAdjustmentDecided $event): void
    {
        if (! in_array($event->status, ['approved', 'auto_approved'], true)) {
            return;
        }
        $adjustment = OrderPriceAdjustment::query()->findOrFail($event->adjustmentId);
        Order::query()->whereKey($event->orderId)->update(['final_total' => $adjustment->new_total, 'total' => $adjustment->new_total]);
    }
}
