<?php

namespace Modules\Admin\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApprovalRequest extends Model
{
    public const TYPE_WALLET_ADJUSTMENT = 'wallet_adjustment';

    protected $fillable = [
        'type', 'payload', 'status', 'requested_by', 'reviewed_by',
        'reason', 'resolution_note', 'result_reference_id', 'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'requested_by' => 'integer',
            'reviewed_by' => 'integer',
            'result_reference_id' => 'integer',
            'resolved_at' => 'datetime',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
