<?php

namespace Modules\Engagement\Services;

use App\Enums\AssignmentLeg;
use App\Enums\OrderStatus;
use App\Support\Audit;
use Illuminate\Database\UniqueConstraintViolationException;
use Modules\Engagement\Enums\RatingsRaterType;
use Modules\Engagement\Enums\RatingsTargetType;
use Modules\Engagement\Events\RatingSubmitted;
use Modules\Engagement\Models\Rating;
use Modules\Logistics\Models\DriverAssignment;
use Modules\Orders\Models\Order;
use RuntimeException;

/**
 * Order ratings: one per (order, customer, target_type), only after the
 * order is delivered (docs/module-contracts.md §2 — ratings table notes).
 * Emits RatingSubmitted; laundries/drivers rating_avg are updated by the
 * listening modules, never here.
 */
class RatingService
{
    public function submit(
        int $orderId,
        int $customerId,
        RatingsTargetType $targetType,
        int $score,
        ?string $comment = null,
    ): Rating {
        $order = Order::query()->findOrFail($orderId);

        if ((int) $order->customer_id !== $customerId) {
            throw new RuntimeException('You can only rate your own orders.');
        }

        if ($order->status !== OrderStatus::Delivered) {
            throw new RuntimeException('Orders can be rated only after delivery.');
        }

        if ($score < 1 || $score > 5) {
            throw new RuntimeException('Score must be between 1 and 5.');
        }

        $existing = Rating::query()
            ->where('order_id', $orderId)
            ->where('rater_type', RatingsRaterType::Customer)
            ->where('target_type', $targetType)
            ->first();

        if ($existing !== null) {
            throw new RuntimeException("This order was already rated ({$targetType->value}).");
        }

        try {
            $rating = Rating::query()->create([
                'order_id' => $orderId,
                'rater_type' => RatingsRaterType::Customer,
                'rater_id' => $customerId,
                'target_type' => $targetType,
                'target_id' => $this->resolveTargetId($order, $targetType),
                'score' => $score,
                'comment' => $comment,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new RuntimeException("This order was already rated ({$targetType->value}).");
        }

        Audit::record('rating.submitted', $rating, new: ['score' => $score, 'target_type' => $targetType->value]);

        event(new RatingSubmitted($rating->id, $orderId, $targetType->value, $rating->target_id, $score));

        return $rating;
    }

    /**
     * The rated party is resolved server-side, never trusted from the
     * client: laundry = the order's laundry, driver = the delivery leg's
     * assigned driver (read-only access to B's table).
     */
    private function resolveTargetId(Order $order, RatingsTargetType $targetType): int
    {
        $targetId = match ($targetType) {
            RatingsTargetType::Laundry => $order->laundry_id,
            RatingsTargetType::Driver => DriverAssignment::query()
                ->where('order_id', $order->id)
                ->where('leg', AssignmentLeg::Delivery)
                ->orderByDesc('id')
                ->value('driver_id'),
        };

        if ($targetId === null) {
            throw new RuntimeException("No {$targetType->value} to rate for order [{$order->id}].");
        }

        return (int) $targetId;
    }
}
