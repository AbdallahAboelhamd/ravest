<?php

namespace Modules\Engagement\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Billing\Models\Payment;
use Modules\Engagement\Database\Factories\ComplaintFactory;
use Modules\Engagement\Enums\ComplaintStatus;
use Modules\Orders\Models\Order;

#[Fillable([
    'user_id',
    'order_id',
    'category',
    'description',
    'status',
    'resolution',
    'liability',
    'attachments',
    'refund_payment_id',
    'resolved_at',
    'resolved_by',
])]
class Complaint extends Model
{
    /** @use HasFactory<ComplaintFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => ComplaintStatus::class,
            'attachments' => 'array',
            'resolved_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function refundPayment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'refund_payment_id');
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
