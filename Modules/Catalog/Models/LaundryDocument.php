<?php

namespace Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class LaundryDocument extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'laundry_id', 'type', 'file_path', 'file_back_path', 'document_number',
        'issued_at', 'expires_at', 'status', 'reviewed_by', 'reviewed_at', 'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'date',
            'expires_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function laundry(): BelongsTo
    {
        return $this->belongsTo(Laundry::class);
    }
}
