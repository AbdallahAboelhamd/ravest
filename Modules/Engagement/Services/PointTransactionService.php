<?php

namespace Modules\Engagement\Services;

use App\Contracts\LoyaltyPointsService;
use App\Support\Money;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Engagement\Enums\PointTransactionReason;
use Modules\Engagement\Models\PointTransaction;
use RuntimeException;

/**
 * Points ledger (skeleton — DEFERRED per client: discounts/points are
 * post-MVP; no apply-points endpoint ships). Implements the C-owned
 * LoyaltyPointsService contract on top of the append-only
 * point_transactions ledger:
 * - UNIQUE(reason, reference_type, reference_id) → idempotent per reference.
 * - Balance never goes negative.
 * - 100 points = 1 SAR, borne by the PLATFORM (cash model v0.2).
 */
class PointTransactionService implements LoyaltyPointsService
{
    public function balance(int $userId): int
    {
        return (int) PointTransaction::query()->where('user_id', $userId)->sum('points');
    }

    /**
     * Append an earn (+) or redeem (−) entry. Idempotent per
     * (reason, reference_type, reference_id); refuses a negative resulting
     * balance under a lock.
     */
    public function award(
        int $userId,
        int $points,
        PointTransactionReason $reason,
        string $referenceType,
        ?int $referenceId = null,
        ?CarbonImmutable $expiresAt = null,
    ): PointTransaction {
        if ($points === 0) {
            throw new RuntimeException('Points amount must be non-zero.');
        }

        return DB::transaction(function () use ($userId, $points, $reason, $referenceType, $referenceId, $expiresAt) {
            if ($points < 0) {
                $balance = $this->balance($userId);
                if ($balance + $points < 0) {
                    throw new RuntimeException("Insufficient points balance: has {$balance}, needs {$points}.");
                }
            }

            try {
                return PointTransaction::query()->create([
                    'user_id' => $userId,
                    'points' => $points,
                    'reason' => $reason,
                    'reference_type' => $referenceType,
                    'reference_id' => $referenceId,
                    'balance_after' => $this->balance($userId) + $points,
                    'expires_at' => $expiresAt,
                ]);
            } catch (UniqueConstraintViolationException) {
                // Already applied for this reference — return the existing row.
                return PointTransaction::query()
                    ->where('user_id', $userId)
                    ->where('reason', $reason)
                    ->where('reference_type', $referenceType)
                    ->where('reference_id', $referenceId)
                    ->firstOrFail();
            }
        });
    }

    public function previewRedemption(int $userId, int $points, Money $maxDiscount): Money
    {
        $balance = $this->balance($userId);
        $usable = min($points, $balance);
        $sar = intdiv(max($usable, 0), Settings::int('points.per_sar') ?: 100);

        $discount = Money::of((string) $sar);

        return $maxDiscount->greaterThan($discount) ? $discount : $maxDiscount;
    }

    public function reserve(int $userId, int $orderId, int $points): Money
    {
        if ($points <= 0) {
            throw new RuntimeException('Points to reserve must be positive.');
        }

        $this->award($userId, -$points, PointTransactionReason::OrderDiscount, 'order', $orderId);

        return $this->discountValue($points);
    }

    public function release(int $orderId): void
    {
        $reservation = PointTransaction::query()
            ->where('reason', PointTransactionReason::OrderDiscount)
            ->where('reference_type', 'order')
            ->where('reference_id', $orderId)
            ->first();

        if ($reservation === null) {
            return;
        }

        // Refund the reserved points as a positive adjustment (reason
        // order_discount is taken by the reservation row — the unique key
        // forbids a second one, so the release is its own ledger entry).
        $this->award($reservation->user_id, abs($reservation->points), PointTransactionReason::AdminAdjustment, 'order_release', $orderId);
    }

    /** 100 points = 1 SAR (points.per_sar setting). */
    private function discountValue(int $points): Money
    {
        $perSar = Settings::int('points.per_sar') ?: 100;

        return Money::of((string) intdiv(max($points, 0), $perSar));
    }
}
