<?php

namespace Modules\LaundryOps\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\LaundryOps\Database\Factories\LaundryCycleFactory;
use Modules\Orders\Enums\LaundryCycleStage;
use Modules\Orders\Models\Order;

class LaundryCycle extends Model
{
    /** @use HasFactory<LaundryCycleFactory> */
    use HasFactory;

    protected $fillable = ['order_id', 'stage', 'staff_id', 'started_at', 'ended_at'];

    protected function casts(): array
    {
        return [
            'stage' => LaundryCycleStage::class,
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    protected static function newFactory(): LaundryCycleFactory
    {
        return LaundryCycleFactory::new();
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }
}
