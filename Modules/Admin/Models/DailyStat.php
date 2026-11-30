<?php

namespace Modules\Admin\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Admin\Database\Factories\DailyStatFactory;
use Modules\Admin\Enums\DailyStatsScope;

#[Fillable([
    'date',
    'scope',
    'scope_id',
    'orders_count',
    'completed_count',
    'cancelled_count',
    'cash_gmv',
    'platform_fees',
    'cash_collected',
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
            'cash_gmv' => 'decimal:2',
            'platform_fees' => 'decimal:2',
            'cash_collected' => 'decimal:2',
        ];
    }
}
