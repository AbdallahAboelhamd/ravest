<?php

namespace Modules\Orders\Services;

use App\Contracts\OrderStateMachine;
use App\Enums\ActorRole;
use App\Enums\OrderStatus;
use App\Models\User;
use App\Support\Actor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Catalog\Models\Laundry;
use Modules\Catalog\Models\LaundryStaff;
use Modules\Orders\Events\OrderCancelled;
use Modules\Orders\Events\OrderCompleted;
use Modules\Orders\Events\OrderStatusChanged;
use Modules\Orders\Exceptions\InvalidOrderTransition;
use Modules\Orders\Exceptions\OrderCancellationNotAllowed;
use Modules\Orders\Models\Order;
use Modules\Orders\Models\OrderStatusHistory;

class OrderStateMachineService implements OrderStateMachine
{
    /** @var array<string, array<string, list<ActorRole>>> */
    private const TRANSITIONS = [
        'pending_payment' => ['created' => [ActorRole::System], 'cancelled' => [ActorRole::System, ActorRole::Customer, ActorRole::Admin, ActorRole::AdminStaff]],
        'created' => ['awaiting_laundry_accept' => [ActorRole::System], 'cancelled' => [ActorRole::Customer, ActorRole::Admin, ActorRole::AdminStaff]],
        'awaiting_laundry_accept' => ['laundry_accepted' => [ActorRole::LaundryStaff], 'cancelled' => [ActorRole::LaundryStaff, ActorRole::System, ActorRole::Customer, ActorRole::Admin, ActorRole::AdminStaff]],
        'laundry_accepted' => ['awaiting_pickup_driver' => [ActorRole::System], 'cancelled' => [ActorRole::Customer, ActorRole::Admin, ActorRole::AdminStaff, ActorRole::System]],
        'awaiting_pickup_driver' => ['pickup_in_transit' => [ActorRole::Driver], 'cancelled' => [ActorRole::Customer, ActorRole::Admin, ActorRole::AdminStaff, ActorRole::System]],
        'pickup_in_transit' => ['picked_up' => [ActorRole::LaundryStaff], 'cancelled' => [ActorRole::Admin, ActorRole::AdminStaff]],
        'picked_up' => ['washing' => [ActorRole::LaundryStaff], 'cancelled' => [ActorRole::Admin, ActorRole::AdminStaff]],
        'washing' => ['ironing' => [ActorRole::LaundryStaff], 'ready' => [ActorRole::LaundryStaff], 'cancelled' => [ActorRole::Admin, ActorRole::AdminStaff]],
        'ironing' => ['ready' => [ActorRole::LaundryStaff], 'cancelled' => [ActorRole::Admin, ActorRole::AdminStaff]],
        'ready' => ['awaiting_delivery_driver' => [ActorRole::System], 'cancelled' => [ActorRole::Admin, ActorRole::AdminStaff]],
        'awaiting_delivery_driver' => ['out_for_delivery' => [ActorRole::Driver], 'cancelled' => [ActorRole::Admin, ActorRole::AdminStaff]],
        'out_for_delivery' => ['delivered' => [ActorRole::Driver], 'cancelled' => [ActorRole::Admin, ActorRole::AdminStaff]],
        'delivered' => ['returned' => [ActorRole::Admin, ActorRole::AdminStaff]],
    ];

    public function transition(int $orderId, OrderStatus $to, Actor $actor, ?string $note = null, array $context = []): Order
    {
        return DB::transaction(function () use ($orderId, $to, $actor, $note): Order {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            $from = $order->status;
            if (! $this->can($order, $to, $actor)) {
                throw new InvalidOrderTransition;
            }

            $now = now();
            $order->status = $to;
            $order->status_changed_at = $now;
            if ($to === OrderStatus::Created) {
                $order->placed_at ??= $now;
            }
            if ($to === OrderStatus::LaundryAccepted) {
                $order->accepted_at = $now;
            }
            if ($to === OrderStatus::Delivered) {
                $order->completed_at = $now;
            }
            if ($to === OrderStatus::Cancelled) {
                $order->cancelled_at = $now;
                $order->cancelled_by_role = $actor->role->value;
                $order->cancel_reason = $note;
            }
            $order->save();

            OrderStatusHistory::query()->create([
                'order_id' => $order->id,
                'from_status' => $from->value,
                'to_status' => $to->value,
                'actor_role' => $actor->role->value,
                'actor_user_id' => $actor->userId,
                'note' => $note,
            ]);

            Event::dispatch(new OrderStatusChanged($order->id, $from->value, $to->value, $actor->role->value, $actor->userId));
            if ($to === OrderStatus::Cancelled) {
                Event::dispatch(new OrderCancelled($order->id, $from->value, $actor->role->value, $note ?? 'cancelled'));
            }
            if ($to === OrderStatus::Delivered) {
                Event::dispatch(new OrderCompleted($order->id));
            }

            return $order->refresh();
        });
    }

    public function can(Order $order, OrderStatus $to, Actor $actor): bool
    {
        $from = $order->status;
        if (! $from instanceof OrderStatus || ! in_array($actor->role, self::TRANSITIONS[$from->value][$to->value] ?? [], true)) {
            return false;
        }
        if ($actor->role === ActorRole::System) {
            return true;
        }

        $user = $actor->userId === null ? null : User::query()->find($actor->userId);
        if ($user === null) {
            return false;
        }

        return match ($actor->role) {
            ActorRole::Customer => $order->customer_id === $user->id && ($to !== OrderStatus::Cancelled || $from->isCustomerCancellable()),
            ActorRole::Admin => $user->hasRole('admin'),
            ActorRole::AdminStaff => $user->hasRole('admin_staff') && $user->can('orders.cancel'),
            ActorRole::LaundryStaff => $this->isLaundryStaffForOrder($user->id, $order->laundry_id),
            ActorRole::Driver => $order->assignments()->where('is_active', true)->whereHas('driver', fn ($query) => $query->where('user_id', $user->id))->exists(),
        };
    }

    public function cancel(int $orderId, Actor $actor, string $reason): Order
    {
        return DB::transaction(function () use ($orderId, $actor, $reason): Order {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);
            if ($actor->role === ActorRole::Customer && (! $order->status->isCustomerCancellable() || $order->customer_id !== $actor->userId)) {
                throw new OrderCancellationNotAllowed;
            }
            if (! $this->can($order, OrderStatus::Cancelled, $actor)) {
                throw new OrderCancellationNotAllowed;
            }

            return $this->transition($orderId, OrderStatus::Cancelled, $actor, $reason);
        });
    }

    private function isLaundryStaffForOrder(int $userId, int $laundryId): bool
    {
        $staff = LaundryStaff::query()->where('laundry_id', $laundryId)->where('user_id', $userId)->first();
        if ($staff !== null && ($staff->permissions === null || in_array('orders.manage', $staff->permissions, true))) {
            return true;
        }

        return Laundry::query()->whereKey($laundryId)->where('owner_id', $userId)->exists()
            && User::query()->whereKey($userId)->first()?->hasRole('laundry_owner', 'web') === true;
    }
}
