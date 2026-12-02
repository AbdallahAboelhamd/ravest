<?php

namespace Modules\Billing\Services;

use App\Contracts\SettlementService as SettlementServiceContract;
use App\Support\Money;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Enums\PaymentStatus;
use Modules\Billing\Enums\PaymentType;
use Modules\Billing\Enums\WalletTransactionReason;
use Modules\Billing\Events\OrderSettled;
use Modules\Billing\Models\OrderSettlement;
use Modules\Billing\Models\Payment;
use Modules\Logistics\Models\DriverAssignment;
use Modules\Logistics\Models\OrderPickup;
use Modules\Orders\Models\Order;
use RuntimeException;

/**
 * Cash model v0.2 settlement: one cash-flow row per order (UNIQUE order_id)
 * plus a platform-fee credit into the platform revenue wallet. Order money
 * (cash to laundry, driver trip fees) moves physically — it is only
 * recorded here as milestones, never distributed to wallets.
 */
class SettlementService implements SettlementServiceContract
{
    public function __construct(private WalletService $wallets) {}

    public function settle(int $orderId): int
    {
        return DB::transaction(function () use ($orderId) {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();

            // Idempotent: one settlement per order — return the existing row.
            $existing = OrderSettlement::query()->where('order_id', $orderId)->first();
            if ($existing !== null) {
                return $existing->id;
            }

            $platformFeeCollected = $this->platformFeeCollected($orderId, (string) $order->platform_fee);

            // Physical-cash milestones recorded by logistics: the driver
            // collected cash_amount_due at pickup, kept the leg fees
            // (pickup_fee + delivery_fee), and handed the remainder to the
            // laundry. Driver leg fees come from the completed assignments.
            $pickup = OrderPickup::query()->where('order_id', $orderId)->first();
            $assignments = DriverAssignment::query()
                ->where('order_id', $orderId)->latest('id')->get()
                ->unique(fn ($a) => $a->leg->value)->keyBy(fn ($a) => $a->leg->value);

            $settlement = OrderSettlement::query()->create([
                'order_id' => $orderId,
                'status' => 'settled',
                'settled_at' => CarbonImmutable::now(),
                'platform_fee_collected' => $platformFeeCollected->toString(),
                'cash_amount_due' => $order->cash_amount_due,
                'cash_collected' => $pickup?->cash_collected_amount,
                'cash_handed_to_laundry' => $pickup?->cash_handed_amount,
                'laundry_price' => $order->items_subtotal,
                'pickup_trip_fee_paid' => $assignments->get('pickup')?->trip_fee_snapshot,
                'delivery_trip_fee_paid' => $assignments->get('delivery')?->trip_fee_snapshot,
                'points_discount_borne_by_platform' => $order->points_discount,
                'platform_net' => $platformFeeCollected->toString(),
            ]);

            if (! $platformFeeCollected->isZero()) {
                // Credit the platform wallet for the fee only, held for the
                // payout hold period (reason=settlement, ref=order).
                $this->wallets->credit(
                    $this->wallets->platformWallet(),
                    $platformFeeCollected,
                    WalletTransactionReason::Settlement,
                    'order',
                    $orderId,
                    availableAt: CarbonImmutable::now()->addHours(Settings::int('payout.hold_hours')),
                );
            }

            event(new OrderSettled($orderId, $settlement->id));

            return $settlement->id;
        });
    }

    public function reverse(int $orderId, string $reason, ?Money $amount = null): void
    {
        DB::transaction(function () use ($orderId, $amount) {
            $settlement = OrderSettlement::query()
                ->where('order_id', $orderId)
                ->lockForUpdate()
                ->first();

            if ($settlement === null) {
                throw new RuntimeException("Cannot reverse order [{$orderId}]: no settlement exists.");
            }

            $alreadyReversed = $settlement->status === 'reversed';
            $fee = Money::of((string) ($settlement->platform_fee_collected ?? '0'));
            $reversal = $amount ?? $fee;

            if (! $alreadyReversed && ! $reversal->isZero()) {
                // Claw the fee back out of the platform wallet. A duplicate
                // (wallet, order, refund_clawback) entry means it is already
                // reversed — the wallet write is idempotent, so this is safe
                // to re-run.
                $this->wallets->debit(
                    $this->wallets->platformWallet(),
                    $reversal,
                    WalletTransactionReason::RefundClawback,
                    'order',
                    $orderId,
                );
            }

            // UNIQUE(order_id): reversal updates this row's status, it never
            // creates a second settlement row.
            if (! $alreadyReversed && $reversal->equals($fee)) {
                $settlement->status = 'reversed';
                $settlement->save();
            }
        });
    }

    /**
     * The fee actually collected online: the paid charge amount for this
     * order. Falls back to the order's platform_fee when the charge is not
     * (yet) visible, so settlement of a fully-cash flow still records 0.
     */
    private function platformFeeCollected(int $orderId, string $fallback): Money
    {
        $paid = Payment::query()
            ->where('order_id', $orderId)
            ->where('type', PaymentType::Charge)
            ->where('status', PaymentStatus::Paid)
            ->value('amount');

        return $paid !== null ? Money::of((string) $paid) : Money::of($fallback);
    }
}
