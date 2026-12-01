<?php

namespace Modules\Logistics\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Logistics\Enums\DriverJobOfferStatus;
use Modules\Logistics\Models\DriverJobOffer;
use Modules\Logistics\Services\DispatchService;
use Modules\Orders\Models\Order;

class ExpireDriverJobOffers extends Command
{
    protected $signature = 'logistics:expire-driver-job-offers';

    protected $description = 'Expire unanswered driver job offers past their deadline.';

    public function handle(DispatchService $dispatch): int
    {
        $expired = DriverJobOffer::query()->where('status', DriverJobOfferStatus::Sent)->where('expires_at', '<=', now())->get(['order_id', 'leg'])->unique(fn (DriverJobOffer $offer): string => $offer->order_id.':'.$offer->leg->value);
        DB::transaction(function (): void {
            DriverJobOffer::query()->where('status', DriverJobOfferStatus::Sent)->where('expires_at', '<=', now())->update(['status' => DriverJobOfferStatus::Expired, 'responded_at' => now()]);
        });
        foreach ($expired as $offer) {
            $order = Order::query()->find($offer->order_id);
            if ($order !== null) {
                $dispatch->dispatch($order, $offer->leg);
            }
        }

        return self::SUCCESS;
    }
}
