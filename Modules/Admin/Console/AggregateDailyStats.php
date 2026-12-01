<?php

namespace Modules\Admin\Console;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Enums\DailyStatsScope;
use Modules\Admin\Models\DailyStat;
use Modules\Orders\Models\Order;
use Throwable;

/**
 * Nightly aggregate into daily_stats (idempotent per date+scope+scope_id).
 * Cash model v0.2: platform_fees come from order_settlements (the only
 * platform income); cash_collected from the settlements' cash milestone.
 */
class AggregateDailyStats extends Command
{
    protected $signature = 'stats:aggregate-daily {--date= : YYYY-MM-DD (defaults to yesterday, UTC)}';

    protected $description = 'Aggregate per-day order/settlement stats into daily_stats (platform, laundry, zone scopes)';

    public function handle(): int
    {
        $date = $this->option('date')
            ? CarbonImmutable::parse((string) $this->option('date'), 'UTC')->toDateString()
            : CarbonImmutable::yesterday('UTC')->toDateString();

        try {
            $counts = $this->aggregate($date);
        } catch (Throwable $e) {
            $this->error("Daily stats aggregation failed for {$date}: {$e->getMessage()}");

            return self::FAILURE;
        }

        $this->info("Aggregated daily stats for {$date}: ".json_encode($counts));

        return self::SUCCESS;
    }

    private function aggregate(string $date): array
    {
        // Orders that were placed / completed / cancelled on $date.
        $placed = Order::query()->whereDate('placed_at', $date);

        $completed = Order::query()
            ->where('status', 'delivered')
            ->whereDate('completed_at', $date)
            ->whereNotNull('completed_at');

        $cancelled = Order::query()
            ->where('status', 'cancelled')
            ->whereDate('cancelled_at', $date)
            ->whereNotNull('cancelled_at');

        $rows = [];

        // Platform scope.
        $rows[] = [
            'scope' => DailyStatsScope::Platform,
            'scope_id' => 0,
            'orders_count' => (int) (clone $placed)->count(),
            'completed_count' => (int) (clone $completed)->count(),
            'cancelled_count' => (int) (clone $cancelled)->count(),
            'cash_gmv' => (string) (clone $completed)->sum('final_total'),
            'platform_fees' => (string) DB::table('order_settlements')
                ->join('orders', 'orders.id', '=', 'order_settlements.order_id')
                ->where('orders.status', 'delivered')
                ->whereDate('orders.completed_at', $date)
                ->sum('order_settlements.platform_fee_collected'),
            'cash_collected' => (string) DB::table('order_settlements')
                ->join('orders', 'orders.id', '=', 'order_settlements.order_id')
                ->where('orders.status', 'delivered')
                ->whereDate('orders.completed_at', $date)
                ->sum('order_settlements.cash_collected'),
        ];

        // Laundry scope (per laundry).
        $laundryRows = (clone $completed)->addSelect('laundry_id')->get();
        $this->aggregateByScope($rows, $laundryRows, 'laundry_id', DailyStatsScope::Laundry, $date);

        // Zone scope (per pickup zone).
        $zoneRows = (clone $completed)->addSelect('pickup_zone_id')->get();
        $this->aggregateByScope($rows, $zoneRows, 'pickup_zone_id', DailyStatsScope::Zone, $date);

        foreach ($rows as $row) {
            // whereDate, not where('date', $date): SQLite stores the DATE
            // column as 'Y-m-d H:i:s' text, so an exact string compare
            // never matches and the upsert would violate the unique key.
            $stat = DailyStat::query()
                ->whereDate('date', $date)
                ->where('scope', $row['scope'])
                ->where('scope_id', $row['scope_id'])
                ->first() ?? new DailyStat;

            $stat->date = $date;
            $stat->scope = $row['scope'];
            $stat->scope_id = $row['scope_id'];
            $stat->orders_count = $row['orders_count'];
            $stat->completed_count = $row['completed_count'];
            $stat->cancelled_count = $row['cancelled_count'];
            $stat->cash_gmv = $row['cash_gmv'];
            $stat->platform_fees = $row['platform_fees'];
            $stat->cash_collected = $row['cash_collected'];
            $stat->save();
        }

        return [
            'rows' => count($rows),
            'platform_orders' => $rows[0]['orders_count'],
            'platform_completed' => $rows[0]['completed_count'],
        ];
    }

    /**
     * One row per scope id from the completed orders of $date, with the
     * placed/cancelled counts restricted to the same scope.
     */
    private function aggregateByScope(array &$rows, $completed, string $groupColumn, DailyStatsScope $scope, string $date): void
    {
        $byScope = $completed->filter(fn ($order) => $order->$groupColumn !== null)
            ->groupBy($groupColumn);

        foreach ($byScope as $scopeId => $orders) {
            $ids = $orders->pluck('id')->all();

            $rows[] = [
                'scope' => $scope,
                'scope_id' => (int) $scopeId,
                'orders_count' => Order::query()->whereDate('placed_at', $date)->whereIn('id', $ids)->count(),
                'completed_count' => count($ids),
                'cancelled_count' => Order::query()->whereDate('cancelled_at', $date)
                    ->where('status', 'cancelled')->whereIn('id', $ids)->count(),
                'cash_gmv' => (string) DB::table('orders')->whereIn('id', $ids)->sum('final_total'),
                'platform_fees' => (string) DB::table('order_settlements')
                    ->whereIn('order_id', $ids)
                    ->sum('platform_fee_collected'),
                'cash_collected' => (string) DB::table('order_settlements')
                    ->whereIn('order_id', $ids)
                    ->sum('cash_collected'),
            ];
        }
    }
}
