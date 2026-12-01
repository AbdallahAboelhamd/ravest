<?php

namespace Tests\Feature\Billing;

use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Enums\InvoiceStatus;
use Modules\Billing\Enums\InvoiceType;
use Modules\Billing\Models\Invoice;
use Modules\Billing\Services\InvoiceService;

class InvoiceSequenceTest extends BillingTestCase
{
    public function test_customer_invoice_carries_the_order_cash_breakdown(): void
    {
        $order = $this->makeOrder(['final_total' => '63.00', 'total' => '63.00', 'platform_fee' => '3.00', 'cash_amount_due' => '60.00']);

        $invoice = app(InvoiceService::class)->createForOrder($order);

        $this->assertSame(InvoiceType::Customer->value, $invoice->type->value);
        $this->assertSame(InvoiceStatus::Issued->value, $invoice->status->value);
        $this->assertSame($order->id, $invoice->order_id);
        $this->assertSame('63.00', (string) $invoice->subtotal);
        $this->assertSame('63.00', (string) $invoice->total);
        $this->assertNotNull($invoice->issued_at);
        $this->assertNull($invoice->paid_at);
        $this->assertSame('60.00', $invoice->metadata['cash_amount_due']);
    }

    public function test_invoice_numbers_are_gapless_and_unique_in_sequence(): void
    {
        $service = app(InvoiceService::class);
        $order = $this->makeOrder();

        for ($i = 1; $i <= 5; $i++) {
            $service->createForOrder($order);
        }

        $numbers = Invoice::orderBy('id')->pluck('invoice_number')->all();
        $this->assertSame(['INV-000001', 'INV-000002', 'INV-000003', 'INV-000004', 'INV-000005'], $numbers);
    }

    public function test_laundry_commission_invoice_links_the_laundry(): void
    {
        $order = $this->makeOrder();

        $invoice = app(InvoiceService::class)->createForLaundryCommission($order->id, $order->laundry_id, Money::of('12.00'));

        $this->assertSame(InvoiceType::LaundryCommission->value, $invoice->type->value);
        $this->assertSame($order->laundry_id, $invoice->laundry_id);
        $this->assertSame('12.00', (string) $invoice->total);
    }

    public function test_invoice_number_is_sequential_after_rollback(): void
    {
        $service = app(InvoiceService::class);
        $order = $this->makeOrder();

        $service->createForOrder($order);

        // An invoice issued inside a transaction that then rolls back must
        // not consume (or duplicate) a number: the next issue continues the
        // gapless sequence.
        try {
            DB::transaction(function () use ($service, $order): void {
                $service->createForOrder($order);
                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException) {
        }

        $second = $service->createForOrder($order);

        $this->assertSame('INV-000002', $second->invoice_number);
        $this->assertSame(2, Invoice::count());
    }
}
