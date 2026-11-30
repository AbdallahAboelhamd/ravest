<?php

namespace Modules\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Billing\Database\Factories\CommissionFactory;
use Modules\Billing\Enums\CommissionScope;
use Modules\Billing\Enums\CommissionType;

#[Fillable([
    'scope',
    'type',
    'value',
    'category_id',
    'laundry_id',
    'effective_from',
    'effective_to',
    'is_active',
])]
class Commission extends Model
{
    /** @use HasFactory<CommissionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'scope' => CommissionScope::class,
            'type' => CommissionType::class,
            'value' => 'decimal:2',
            'effective_from' => 'datetime',
            'effective_to' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function laundry(): BelongsTo
    {
        return $this->belongsTo(Laundry::class);
    }
}
