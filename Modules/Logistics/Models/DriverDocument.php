<?php

namespace Modules\Logistics\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Logistics\Database\Factories\DriverDocumentFactory;
use Modules\Logistics\Enums\DriverDocumentType;

class DriverDocument extends Model
{
    /** @use HasFactory<DriverDocumentFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = [
        'driver_id', 'type', 'file_path', 'file_back_path', 'document_number', 'issued_at',
        'birth_year', 'status', 'reviewed_by', 'reviewed_at', 'expires_at',
        'rejection_reason', 'is_current',
    ];

    protected function casts(): array
    {
        return [
            'type' => DriverDocumentType::class,
            'reviewed_at' => 'datetime',
            'expires_at' => 'datetime',
            'issued_at' => 'date',
            'birth_year' => 'integer',
            'is_current' => 'boolean',
        ];
    }

    protected static function newFactory(): DriverDocumentFactory
    {
        return DriverDocumentFactory::new();
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
