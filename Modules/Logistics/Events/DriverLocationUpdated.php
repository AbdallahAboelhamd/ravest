<?php

namespace Modules\Logistics\Events;

use App\Enums\OrderStatus;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class DriverLocationUpdated implements ShouldBroadcast, ShouldDispatchAfterCommit, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, InteractsWithSockets, SerializesModels;

    public function __construct(
        public int $orderId,
        public string $leg,
        public int $driverId,
        public string $lat,
        public string $lng,
        public string $recordedAt,
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("order.{$this->orderId}")];
    }

    public function broadcastAs(): string
    {
        return 'DriverLocationUpdated';
    }

    /**
     * Driver coordinates are only exposed while the order is physically
     * moving — same privacy rule as the tracking endpoint.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $status = DB::table('orders')->where('id', $this->orderId)->value('status');
        $inTransit = in_array($status, [OrderStatus::PickupInTransit->value, OrderStatus::OutForDelivery->value], true);

        return [
            'order_id' => $this->orderId,
            'leg' => $this->leg,
            'driver_id' => $this->driverId,
            'lat' => $inTransit ? $this->lat : null,
            'lng' => $inTransit ? $this->lng : null,
            'recorded_at' => $this->recordedAt,
        ];
    }
}
