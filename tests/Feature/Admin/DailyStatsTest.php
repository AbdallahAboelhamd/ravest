<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Modules\Admin\Models\DailyStat;
use Modules\Billing\Services\SettlementService;
use Modules\Catalog\Database\Factories\ServiceZoneFactory;
use Modules\Orders\Database\Factories\OrderFactory;
use Tests\TestCase;

class DailyStatsTest extends TestCase
{
    use RefreshDatabase;

    private const DATE = '2026-02-10';

    public function test_aggregation_creates_platform_laundry_and_zone_rows(): void
    {
        $customer = User::factory()->create();
        $zone = ServiceZoneFactory::new()->create();

        // One completed order with a settled platform fee.
        $completed = OrderFactory::new()->create([
            'customer_id' => $customer->id,
            'status' => OrderStatus::Delivered,
            'pickup_zone_id' => $zone->id,
            'final_total' => '63.00',
            'cash_amount_due' => '63.00',
            'placed_at' => self::DATE.' 09:00:00',
            'completed_at' => self::DATE.' 15:00:00',
        ]);
        app(SettlementService::class)->settle($completed->id);

        // One order placed and cancelled on the same day, different laundry.
        OrderFactory::new()->create([
            'customer_id' => $customer->id,
            'status' => OrderStatus::Cancelled,
            'pickup_zone_id' => $zone->id,
            'final_total' => '0.00',
            'placed_at' => self::DATE.' 10:00:00',
            'cancelled_at' => self::DATE.' 11:00:00',
        ]);

        // Yesterday's noise: must not be counted.
        OrderFactory::new()->create([
            'customer_id' => $customer->id,
            'status' => OrderStatus::Delivered,
            'placed_at' => '2026-02-09 09:00:00',
            'completed_at' => '2026-02-09 15:00:00',
        ]);

        Artisan::call('stats:aggregate-daily', ['--date' => self::DATE]);

        $platform = DailyStat::where('scope', 'platform')->where('scope_id', 0)->sole();
        $this->assertSame(2, $platform->orders_count, 'two orders placed on the date');
        $this->assertSame(1, $platform->completed_count);
        $this->assertSame(1, $platform->cancelled_count);
        $this->assertSame('63.00', (string) $platform->cash_gmv, 'cancelled orders carry no GMV');
        $this->assertSame('3.00', (string) $platform->platform_fees);
        // The cash the rider collected is tracked on the settlement row;
        // this order's settlement predates any rider cash confirmation.
        $this->assertSame('0.00', (string) $platform->cash_collected);

        // Scope rows: one per laundry, one per pickup zone.
        $this->assertSame(1, DailyStat::where('scope', 'laundry')->count());
        $zoneRow = DailyStat::where('scope', 'zone')->where('scope_id', $zone->id)->sole();
        $this->assertSame(1, $zoneRow->completed_count);
    }

    public function test_rerunning_the_aggregation_is_idempotent(): void
    {
        $customer = User::factory()->create();
        OrderFactory::new()->create([
            'customer_id' => $customer->id,
            'status' => OrderStatus::Delivered,
            'final_total' => '63.00',
            'placed_at' => self::DATE.' 09:00:00',
            'completed_at' => self::DATE.' 15:00:00',
        ]);

        Artisan::call('stats:aggregate-daily', ['--date' => self::DATE]);
        Artisan::call('stats:aggregate-daily', ['--date' => self::DATE]);

        $this->assertSame(1, DailyStat::where('scope', 'platform')->count(), 'UNIQUE (date, scope, scope_id) upsert');
        $this->assertSame('63.00', (string) DailyStat::where('scope', 'platform')->sole()->cash_gmv);
    }
}
