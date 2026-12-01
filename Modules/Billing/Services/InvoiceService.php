<?php

namespace Modules\Billing\Services;

use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Enums\InvoiceStatus;
use Modules\Billing\Enums\InvoiceType;
use Modules\Billing\Models\Invoice;
use Modules\Orders\Models\Order;

/**
 * Invoice issuing with a gapless invoice_number sequence. The sequence is
 * advanced under a lock on the last invoice row (AGENT_MISTRAL.md Phase 3),
 * so two concurrent issues can never draw the same — or skip — a number.
 */
class InvoiceService
{
    /**
     * Customer invoice for an order: the cash breakdown the customer paid
     * (final_total). ZATCA fields stay null until the ZATCA phase.
     */
    public function createForOrder(Order $order): Invoice
    {
        $total = Money::of((string) ($order->final_total ?? $order->total));

        return $this->issue(
            type: InvoiceType::Customer,
            orderId: $order->id,
            subtotal: $total,
            total: $total,
            metadata: [
                'cash_amount_due' => $order->cash_amount_due,
                'platform_fee' => $order->platform_fee,
                'points_discount' => $order->points_discount,
            ],
        );
    }

    /**
     * Commission invoice for a laundry (cash model v0.2: issued only when
     * the platform actually owes/collects a commission — unused today).
     */
    public function createForLaundryCommission(int $orderId, int $laundryId, Money $commission): Invoice
    {
        return $this->issue(
            type: InvoiceType::LaundryCommission,
            orderId: $orderId,
            laundryId: $laundryId,
            subtotal: $commission,
            total: $commission,
        );
    }

    private function issue(
        InvoiceType $type,
        ?int $orderId = null,
        ?int $laundryId = null,
        ?Money $subtotal = null,
        ?Money $vat = null,
        ?Money $total = null,
        array $metadata = [],
    ): Invoice {
        return DB::transaction(function () use ($type, $orderId, $laundryId, $subtotal, $vat, $total, $metadata) {
            $number = $this->nextNumber();

            return Invoice::query()->create([
                'order_id' => $orderId,
                'laundry_id' => $laundryId,
                'type' => $type,
                'invoice_number' => $number,
                'subtotal' => $subtotal?->toString(),
                'vat_amount' => $vat?->toString(),
                'total' => $total?->toString(),
                'status' => InvoiceStatus::Issued,
                'issued_at' => CarbonImmutable::now(),
                'metadata' => $metadata,
            ]);
        });
    }

    /**
     * Gapless sequence: lock the newest invoice row, then take the next
     * number. Format INV-000001. Every caller serializes on this lock, so
     * numbers are handed out without gaps or duplicates.
     */
    private function nextNumber(): string
    {
        $last = Invoice::query()->orderByDesc('id')->lockForUpdate()->first();

        $seq = $last === null
            ? 0
            : (int) substr($last->invoice_number, strlen('INV-'));

        return 'INV-'.str_pad((string) ($seq + 1), 6, '0', STR_PAD_LEFT);
    }
}
