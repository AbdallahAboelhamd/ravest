<?php

namespace Modules\LaundryOps\Services;

use App\Contracts\OrderPricingService;
use App\Contracts\OrderStateMachine;
use App\Enums\ActorRole;
use App\Enums\OrderStatus;
use App\Support\Actor;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Models\Laundry;
use Modules\Catalog\Models\LaundryStaff;
use Modules\LaundryOps\Events\PriceAdjustmentDecided;
use Modules\LaundryOps\Events\PriceAdjustmentRequested;
use Modules\LaundryOps\Models\LaundryCycle;
use Modules\LaundryOps\Models\LaundryOrderNote;
use Modules\LaundryOps\Models\OrderPriceAdjustment;
use Modules\Orders\Enums\LaundryCycleStage;
use Modules\Orders\Enums\PriceAdjustmentStatus;
use Modules\Orders\Models\Order;

class LaundryOperationsService
{
    public function __construct(private readonly OrderPricingService $pricing, private readonly OrderStateMachine $stateMachine) {}

    public function accept(int $orderId, int $staffId): Order
    {
        $order = $this->ownedOrder($orderId, $staffId);
        $this->stateMachine->transition($order->id, OrderStatus::LaundryAccepted, new Actor(ActorRole::LaundryStaff, $staffId));

        return $this->stateMachine->transition($order->id, OrderStatus::AwaitingPickupDriver, Actor::system(), 'Laundry accepted; dispatch pickup');
    }

    public function reject(int $orderId, int $staffId, string $reason): Order
    {
        $order = $this->ownedOrder($orderId, $staffId);

        return $this->stateMachine->transition($order->id, OrderStatus::Cancelled, new Actor(ActorRole::LaundryStaff, $staffId), $reason);
    }

    public function advanceCycle(int $orderId, int $staffId, LaundryCycleStage $stage, ?string $note = null): LaundryCycle
    {
        return DB::transaction(function () use ($orderId, $staffId, $stage, $note): LaundryCycle {
            $order = $this->ownedOrder($orderId, $staffId, true);
            $current = LaundryCycle::query()->where('order_id', $orderId)->whereNull('ended_at')->lockForUpdate()->latest('id')->first();
            $stages = array_values(LaundryCycleStage::cases());
            $index = array_search($stage, $stages, true);
            if ($index === false || ($current === null && $index !== 0) || ($current !== null && $index !== array_search($current->stage, $stages, true) + 1)) {
                throw ValidationException::withMessages(['stage' => 'Laundry cycle stages must advance one step at a time.']);
            }
            $current?->update(['ended_at' => now()]);
            $cycle = LaundryCycle::query()->create(['order_id' => $orderId, 'staff_id' => $staffId, 'stage' => $stage, 'started_at' => now()]);
            if ($note !== null) {
                LaundryOrderNote::query()->create(['order_id' => $orderId, 'staff_id' => $staffId, 'note' => $note]);
            }
            $to = match ($stage) {
                LaundryCycleStage::Washing => OrderStatus::Washing,
                LaundryCycleStage::Ironing => OrderStatus::Ironing,
                LaundryCycleStage::Ready => OrderStatus::Ready,
                default => null,
            };
            if ($to !== null && $order->status !== $to) {
                $this->stateMachine->transition($orderId, $to, new Actor(ActorRole::LaundryStaff, $staffId), 'Laundry cycle: '.$stage->value);
                if ($to === OrderStatus::Ready) {
                    $this->stateMachine->transition($orderId, OrderStatus::AwaitingDeliveryDriver, Actor::system(), 'Ready for delivery');
                }
            }

            return $cycle;
        });
    }

    /** @param list<array{order_item_id: int, actual_quantity?: string|null, actual_weight_kg?: string|null}> $actuals */
    public function requestPriceAdjustment(int $orderId, int $staffId, array $actuals, string $reason): OrderPriceAdjustment
    {
        $this->ownedOrder($orderId, $staffId, true);

        return DB::transaction(function () use ($orderId, $staffId, $actuals, $reason): OrderPriceAdjustment {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            abort_if($order->priceAdjustments()->where('status', PriceAdjustmentStatus::PendingCustomer)->exists(), 409, 'A customer decision is already pending.');
            $this->pricing->recordActuals($orderId, $actuals);
            $result = $this->pricing->recalculateFromActuals($orderId);
            $oldTotal = Money::of((string) ($order->final_total ?? $order->estimated_total));
            $newTotal = $result->total;
            $delta = $newTotal->sub($oldTotal);
            if ($delta->isZero()) {
                throw ValidationException::withMessages(['actuals' => 'The recorded actuals do not change the order total.']);
            }

            $absoluteDelta = str_starts_with($delta->toString(), '-') ? substr($delta->toString(), 1) : $delta->toString();
            $percent = $oldTotal->isZero() ? '100' : bcmul(bcdiv($absoluteDelta, $oldTotal->toString(), 6), '100', 2);
            $threshold = (string) Settings::get('price_adjustment.auto_approve_threshold_percent', '0');
            $status = bccomp($percent, $threshold, 2) <= 0 ? PriceAdjustmentStatus::AutoApproved : PriceAdjustmentStatus::PendingCustomer;
            $adjustment = OrderPriceAdjustment::query()->create([
                'order_id' => $orderId,
                'staff_id' => $staffId,
                'old_total' => $oldTotal->toString(),
                'new_total' => $newTotal->toString(),
                'reason' => $reason,
                'status' => $status,
                'decided_at' => $status === PriceAdjustmentStatus::AutoApproved ? now() : null,
            ]);
            Event::dispatch(new PriceAdjustmentRequested($adjustment->id, $orderId, $oldTotal->toString(), $newTotal->toString(), $status->value));
            if ($status === PriceAdjustmentStatus::AutoApproved) {
                $this->emitDecision($adjustment);
            }

            return $adjustment;
        });
    }

    public function decidePriceAdjustment(int $adjustmentId, int $customerId, bool $approve): OrderPriceAdjustment
    {
        return DB::transaction(function () use ($adjustmentId, $customerId, $approve): OrderPriceAdjustment {
            $adjustment = OrderPriceAdjustment::query()->lockForUpdate()->findOrFail($adjustmentId);
            abort_unless($adjustment->order()->where('customer_id', $customerId)->exists(), 403);
            abort_unless($adjustment->status === PriceAdjustmentStatus::PendingCustomer, 409);
            $status = $approve ? PriceAdjustmentStatus::Approved : PriceAdjustmentStatus::Rejected;
            $adjustment->update(['status' => $status, 'decided_at' => now()]);
            $this->emitDecision($adjustment->refresh());

            return $adjustment->refresh();
        });
    }

    private function emitDecision(OrderPriceAdjustment $adjustment): void
    {
        $delta = Money::of((string) $adjustment->new_total)->sub(Money::of((string) $adjustment->old_total));
        Event::dispatch(new PriceAdjustmentDecided($adjustment->id, $adjustment->order_id, $adjustment->status->value, $delta->toString()));
    }

    private function ownedOrder(int $orderId, int $staffId, bool $mustBeAccepted = false): Order
    {
        $staff = LaundryStaff::query()->where('user_id', $staffId)->first();
        $laundryId = $staff?->laundry_id ?? Laundry::query()->where('owner_id', $staffId)->value('id');
        abort_if($laundryId === null, 403);
        if ($staff !== null && $staff->permissions !== null && ! in_array('orders.manage', $staff->permissions, true)) {
            abort(403);
        }
        $order = Order::query()->where('laundry_id', $laundryId)->findOrFail($orderId);
        if ($mustBeAccepted && ! in_array($order->status, [OrderStatus::PickedUp, OrderStatus::Washing, OrderStatus::Ironing], true)) {
            abort(409, 'Order is not in a laundry processing state.');
        }

        return $order;
    }
}
