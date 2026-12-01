<?php

namespace Modules\Orders\Listeners;

use Illuminate\Support\Facades\DB;
use Modules\Orders\Events\OrderCancelled;
use Modules\Orders\Models\OfferRedemption;

class ReleaseOfferOnOrderCancelled
{
    public function handle(OrderCancelled $event): void
    {
        DB::transaction(function () use ($event): void {
            $redemption = OfferRedemption::query()->where('order_id', $event->orderId)
                ->whereNull('released_at')->lockForUpdate()->first();
            if ($redemption === null) {
                return;
            }

            $redemption->released_at = now();
            $redemption->save();
            $offer = $redemption->offer()->lockForUpdate()->first();
            if ($offer !== null && $offer->used_count > 0) {
                $offer->decrement('used_count');
            }
        });
    }
}
