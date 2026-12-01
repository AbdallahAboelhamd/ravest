<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Modules\Billing\Services\SettlementService;
use Modules\Catalog\Database\Factories\ServiceZoneFactory;
use Modules\Orders\Database\Factories\OrderFactory;

class ReportsTest extends AdminTestCase
{
    private const DATE = '2026-02-10';

    private function seedOneDay(): void
    {
        $customer = User::factory()->create();
        $zone = ServiceZoneFactory::new()->create();

        $completed = OrderFactory::new()->create([
            'customer_id' => $customer->id,
            'status' => OrderStatus::Delivered,
            'pickup_zone_id' => $zone->id,
            'final_total' => '63.00',
            'placed_at' => self::DATE.' 09:00:00',
            'completed_at' => self::DATE.' 15:00:00',
        ]);
        app(SettlementService::class)->settle($completed->id);

        OrderFactory::new()->create([
            'customer_id' => $customer->id,
            'status' => OrderStatus::Cancelled,
            'pickup_zone_id' => $zone->id,
            'final_total' => '0.00',
            'placed_at' => self::DATE.' 10:00:00',
            'cancelled_at' => self::DATE.' 11:00:00',
        ]);

        Artisan::call('stats:aggregate-daily', ['--date' => self::DATE]);
    }

    public function test_reports_require_reports_view(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $this->actingAs($customer)->getJson('/api/v1/admin/reports/daily')->assertForbidden();

        $viewer = $this->userWithPermission(UserRole::AdminStaff, 'reports.view');
        $this->actingAs($viewer)->getJson('/api/v1/admin/reports/daily')->assertOk();
    }

    public function test_daily_report_returns_the_aggregated_platform_row(): void
    {
        $this->seedOneDay();
        $viewer = $this->userWithPermission(UserRole::AdminStaff, 'reports.view');

        $response = $this->actingAs($viewer)
            ->getJson('/api/v1/admin/reports/daily?date='.self::DATE.'&scope=platform')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $row = $response->json('data.0');
        $this->assertSame('platform', $row['scope']);
        $this->assertSame(2, $row['orders_count']);
        $this->assertSame(1, $row['completed_count']);
        $this->assertSame(1, $row['cancelled_count']);
        $this->assertSame('63.00', $row['cash_gmv']);
        $this->assertSame('3.00', $row['platform_fees']);
    }

    public function test_laundry_and_zone_scopes_are_included_when_asked(): void
    {
        $this->seedOneDay();
        $viewer = $this->userWithPermission(UserRole::AdminStaff, 'reports.view');

        $scopes = $this->actingAs($viewer)
            ->getJson('/api/v1/admin/reports/daily?date='.self::DATE)
            ->assertOk()
            ->collect('data')
            ->pluck('scope')
            ->unique()
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['laundry', 'platform', 'zone'], $scopes);
    }

    public function test_date_range_report_covers_both_days(): void
    {
        $this->seedOneDay();
        Artisan::call('stats:aggregate-daily', ['--date' => '2026-02-11']);
        $viewer = $this->userWithPermission(UserRole::AdminStaff, 'reports.view');

        $dates = $this->actingAs($viewer)
            ->getJson('/api/v1/admin/reports/daily?from=2026-02-10&to=2026-02-11&scope=platform')
            ->assertOk()
            ->collect('data')
            ->pluck('date')
            ->all();

        $this->assertSame(['2026-02-10', '2026-02-11'], $dates);
    }
}
