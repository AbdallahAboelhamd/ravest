<?php

namespace App\Models;

use App\Enums\DailyStatsScope;
use Database\Factories\DailyStatFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'date',
    'scope',
    'scope_id',
    'orders_count',
    'completed_count',
    'cancelled_count',
    'gmv',
    'platform_commission',
    'driver_earnings',
    'laundry_earnings',
])]
class DailyStat extends Model
{
    /** @use HasFactory<DailyStatFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'scope' => DailyStatsScope::class,
            'date' => 'date',
            'gmv' => 'decimal:2',
            'platform_commission' => 'decimal:2',
            'driver_earnings' => 'decimal:2',
            'laundry_earnings' => 'decimal:2',
        ];
    }
}
