<?php

namespace Modules\LaundryOps\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\LaundryOps\Database\Factories\LaundryOrderNoteFactory;
use Modules\Orders\Models\Order;

class LaundryOrderNote extends Model
{
    /** @use HasFactory<LaundryOrderNoteFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = ['order_id', 'staff_id', 'note'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    protected static function newFactory(): LaundryOrderNoteFactory
    {
        return LaundryOrderNoteFactory::new();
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
